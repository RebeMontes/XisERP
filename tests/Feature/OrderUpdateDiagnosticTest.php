<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderAsset;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderUpdateDiagnosticTest extends TestCase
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
            $table->foreignId('technician_id');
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

        Schema::create('diagnostic_tests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_order_diagnostic_id');
            $table->string('test_name', 120);
            $table->string('tool_used', 120)->nullable();
            $table->text('result');
            $table->string('status', 20)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('performed_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach ([
            'diagnostic_tests',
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

    public function test_order_update_saves_test_result_and_validates_required_fields_and_column_lengths(): void
    {
        ['technician' => $technician, 'order' => $order, 'orderAsset' => $orderAsset]
            = $this->createOrderContext();

        $response = $this->actingAs($technician, 'api')
            ->postJson("/api/service-orders/{$order->id}/update", $this->payload($orderAsset->id, $technician->id, [
                'test_name' => 'Prueba de encendido',
                'result' => 'Funcionó',
            ]));

        $response->assertOk();
        $this->assertDatabaseHas('diagnostic_tests', [
            'service_order_diagnostic_id' => 1,
            'test_name' => 'Prueba de encendido',
            'result' => 'Funcionó',
        ]);

        $invalidTests = [
            [['test_name' => 'Prueba sin resultado'], 'assets.0.tests.0.result'],
            [['test_name' => 'Prueba sin resultado', 'result' => ''], 'assets.0.tests.0.result'],
            [['test_name' => str_repeat('T', 121), 'result' => 'Resultado'], 'assets.0.tests.0.test_name'],
            [['test_name' => 'Prueba', 'tool_used' => str_repeat('H', 121), 'result' => 'Resultado'], 'assets.0.tests.0.tool_used'],
            [['test_name' => 'Prueba', 'status' => str_repeat('S', 21), 'result' => 'Resultado'], 'assets.0.tests.0.status'],
        ];

        foreach ($invalidTests as [$test, $errorField]) {
            $response = $this->postJson(
                "/api/service-orders/{$order->id}/update",
                $this->payload($orderAsset->id, $technician->id, $test),
            );

            $response->assertUnprocessable()
                ->assertJsonValidationErrors($errorField);
        }

        $this->assertDatabaseCount('diagnostic_tests', 1);
    }

    public function test_show_returns_existing_tests_when_opening_order_for_edit(): void
    {
        ['technician' => $technician, 'order' => $order, 'orderAsset' => $orderAsset]
            = $this->createOrderContext();

        $diagnostic = $orderAsset->diagnostic()->create([
            'technician_id' => $technician->id,
            'diagnosis_text' => 'Diagnóstico guardado',
            'result_code' => 'ok',
        ]);
        $diagnostic->tests()->create([
            'test_name' => 'Prueba ya guardada',
            'result' => 'Resultado persistido',
        ]);

        $response = $this->actingAs($technician, 'api')
            ->getJson("/api/service-orders/{$order->id}/update");

        $response->assertOk()
            ->assertJsonPath('data.assets.0.diagnostic.tests.0.test_name', 'Prueba ya guardada')
            ->assertJsonPath('data.assets.0.diagnostic.tests.0.result', 'Resultado persistido');
    }

    private function createOrderContext(): array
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
        $order = ServiceOrder::create([
            'customer_id' => $customer->id,
            'technician_id' => $technician->id,
            'created_by' => $technician->id,
            'order_number' => 'ORD-TEST-1',
            'service_type' => 'repair',
            'priority' => 'normal',
            'status' => 'received',
            'received_at' => now(),
            'subtotal' => 100,
            'tax_amount' => 16,
            'total' => 116,
            'amount_paid' => 50,
            'balance_due' => 66,
            'warranty_days' => 30,
        ]);
        $orderAsset = ServiceOrderAsset::create([
            'service_order_id' => $order->id,
            'customer_asset_id' => $customerAsset->id,
            'received_at' => $order->received_at,
            'status' => 'received',
        ]);

        return compact('technician', 'order', 'orderAsset');
    }

    private function payload(int $orderAssetId, int $technicianId, array $test): array
    {
        return [
            'order' => [
                'technician_id' => $technicianId,
                'service_type' => 'repair',
                'priority' => 'normal',
                'status' => 'received',
                'promised_at' => null,
                'subtotal' => 100,
                'tax_amount' => 16,
                'total' => 116,
                'amount_paid' => 50,
                'balance_due' => 66,
                'warranty_days' => 30,
            ],
            'assets' => [
                [
                    'id' => $orderAssetId,
                    'status' => 'received',
                    'diagnostic' => [
                        'diagnosis_text' => 'Diagnóstico de prueba',
                        'result_code' => 'ok',
                    ],
                    'tests' => [$test],
                ],
            ],
        ];
    }
}
