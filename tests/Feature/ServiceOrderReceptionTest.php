<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ServiceOrderReceptionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('role')->default('technician');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('customer_number')->unique();
            $table->string('legal_name');
            $table->string('country');
            $table->timestamps();
        });

        Schema::create('customer_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id');
            $table->string('asset_type');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('service_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id');
            $table->foreignId('technician_id');
            $table->foreignId('created_by');
            $table->string('order_number')->unique();
            $table->string('service_type');
            $table->string('priority');
            $table->string('status');
            $table->dateTime('received_at');
            $table->dateTime('promised_at')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->decimal('balance_due', 14, 2)->default(0);
            $table->unsignedSmallInteger('warranty_days');
            $table->timestamps();
        });

        Schema::create('service_order_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_order_id');
            $table->foreignId('customer_asset_id');
            $table->text('reported_problem')->nullable();
            $table->text('requested_service')->nullable();
            $table->text('physical_condition')->nullable();
            $table->json('accessories')->nullable();
            $table->text('reception_notes')->nullable();
            $table->dateTime('received_at');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('service_order_diagnostics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_order_asset_id');
            $table->text('diagnosis_text');
            $table->string('result_code');
            $table->string('severity')->nullable();
            $table->string('cause_type')->nullable();
            $table->text('cause_text')->nullable();
            $table->json('affected_components')->nullable();
            $table->text('recommended_solution')->nullable();
            $table->text('risks_notes')->nullable();
            $table->dateTime('diagnosed_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach ([
            'service_order_diagnostics',
            'service_order_assets',
            'service_orders',
            'customer_assets',
            'customers',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_reception_persists_server_calculated_order_amounts(): void
    {
        ['technician' => $technician, 'serviceOrder' => $serviceOrder, 'customerAsset' => $customerAsset]
            = $this->createReceptionContext();

        $response = $this->actingAs($technician, 'api')
            ->postJson("/api/service-orders/{$serviceOrder->id}/reception", [
                'order' => [
                    'technician_id' => $technician->id,
                    'service_type' => 'repair',
                    'priority' => 'normal',
                    'status' => 'received',
                    'promised_at' => null,
                    'subtotal' => 100,
                    'tax_amount' => 16,
                    'amount_paid' => 50,
                    'warranty_days' => 30,
                    'total' => 1,
                    'balance_due' => 0,
                ],
                'assets' => [
                    [
                        'customer_asset_id' => $customerAsset->id,
                        'status' => 'received',
                        'reported_problem' => 'No enciende',
                    ],
                ],
            ]);

        $response->assertOk();

        $this->assertDatabaseHas('service_orders', [
            'id' => $serviceOrder->id,
            'subtotal' => 100,
            'tax_amount' => 16,
            'amount_paid' => 50,
            'total' => 116,
            'balance_due' => 66,
        ]);

        $storedOrder = $serviceOrder->fresh();
        $this->assertSame(116.0, (float) $storedOrder->total);
        $this->assertSame(66.0, (float) $storedOrder->balance_due);
    }

    public function test_returns_422_when_amount_paid_exceeds_total(): void
    {
        ['technician' => $technician, 'serviceOrder' => $serviceOrder, 'customerAsset' => $customerAsset]
            = $this->createReceptionContext();

        $response = $this->actingAs($technician, 'api')
            ->postJson("/api/service-orders/{$serviceOrder->id}/reception", [
                'order' => [
                    'technician_id' => $technician->id,
                    'service_type' => 'repair',
                    'priority' => 'normal',
                    'status' => 'received',
                    'promised_at' => null,
                    'subtotal' => 100,
                    'tax_amount' => 16,
                    'amount_paid' => 117,
                    'warranty_days' => 30,
                ],
                'assets' => [
                    [
                        'customer_asset_id' => $customerAsset->id,
                        'status' => 'received',
                        'reported_problem' => 'No enciende',
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('order.amount_paid');

        $this->assertSame(
            'El monto pagado no puede exceder el total.',
            $response->json('errors')['order.amount_paid'][0],
        );

        $this->assertDatabaseHas('service_orders', [
            'id' => $serviceOrder->id,
            'total' => 0,
            'balance_due' => 0,
        ]);
    }

    /**
     * @return array{technician: User, serviceOrder: ServiceOrder, customerAsset: CustomerAsset}
     */
    private function createReceptionContext(): array
    {
        $technician = User::factory()->create();
        $customer = Customer::create([
            'user_id' => $technician->id,
            'customer_number' => 'C-TEST',
            'legal_name' => 'Cliente de prueba',
            'country' => 'Mexico',
        ]);
        $customerAsset = CustomerAsset::create([
            'customer_id' => $customer->id,
            'asset_type' => 'computer',
            'name' => 'Equipo de prueba',
        ]);
        $serviceOrder = ServiceOrder::create([
            'customer_id' => $customer->id,
            'technician_id' => $technician->id,
            'created_by' => $technician->id,
            'order_number' => 'ORD-TEST-1',
            'service_type' => 'repair',
            'priority' => 'normal',
            'status' => 'received',
            'received_at' => now(),
            'subtotal' => 0,
            'tax_amount' => 0,
            'total' => 0,
            'amount_paid' => 0,
            'balance_due' => 0,
            'warranty_days' => 0,
        ]);

        return compact('technician', 'serviceOrder', 'customerAsset');
    }
}
