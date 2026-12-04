<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\DiagnosticTest;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderAsset;
use App\Models\ServiceOrderDiagnostic;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

class ServiceOrderPdfTest extends TestCase
{
    public function test_it_generates_a_pdf_with_order_asset_diagnostic_and_test_data(): void
    {
        $order = new ServiceOrder([
            'order_number' => 'ORD-2026-0001',
            'service_type' => 'Reparación',
            'priority' => 'urgent',
            'status' => 'received',
            'received_at' => '2026-12-01 10:00:00',
            'promised_at' => '2026-12-02 10:00:00',
            'warranty_days' => 30,
            'subtotal' => 100,
            'tax_amount' => 16,
            'total' => 116,
            'amount_paid' => 50,
            'balance_due' => 66,
        ]);
        $order->setRelation('customer', new Customer(['trade_name' => 'Cliente de prueba']));
        $order->setRelation('technician', new User(['name' => 'Técnico responsable']));

        $diagnostic = new ServiceOrderDiagnostic([
            'diagnosis_text' => 'Prueba de diagnóstico',
            'result_code' => 'passed',
            'severity' => 'alta',
            'cause_type' => 'hardware',
            'cause_text' => 'Componente defectuoso',
            'affected_components' => ['Disco'],
            'recommended_solution' => 'Reemplazar componente',
            'risks_notes' => 'Sin riesgos',
            'diagnosed_at' => '2026-12-01 11:00:00',
        ]);
        $diagnostic->setRelation('user', new User(['name' => 'Técnico de diagnóstico']));
        $diagnostic->setRelation('tests', collect([
            new DiagnosticTest([
                'test_name' => 'Prueba de encendido',
                'tool_used' => 'Multímetro',
                'result' => 'passed',
                'status' => 'passed',
                'notes' => 'Correcta',
                'performed_at' => '2026-12-01 11:30:00',
            ]),
        ]));

        $asset = new ServiceOrderAsset([
            'status' => 'received',
            'received_at' => '2026-12-01 10:00:00',
            'reported_problem' => 'No enciende',
            'requested_service' => 'Diagnosticar',
            'physical_condition' => 'Buen estado',
            'reception_notes' => 'Sin golpes',
            'accessories' => ['Cargador'],
        ]);
        $asset->setRelation('customerAsset', new CustomerAsset([
            'name' => 'Laptop de prueba',
            'serial_number' => 'SER-123',
        ]));
        $asset->setRelation('diagnostic', $diagnostic);
        $order->setRelation('assets', collect([$asset]));

        $labels = [
            'priority' => ['urgent' => 'Urgente'],
            'order_status' => ['received' => 'Recibida'],
            'asset_status' => ['received' => 'Recibido'],
            'severity' => ['alta' => 'Alta'],
            'result' => ['passed' => 'Aprobado'],
            'test_status' => ['passed' => 'Aprobada'],
            'cause_type' => ['hardware' => 'Hardware'],
        ];
        $html = view('pdf.service-order', compact('order', 'labels'))->render();

        $this->assertStringContainsString('Laptop de prueba', $html);
        $this->assertStringContainsString('Prueba de encendido', $html);
        $this->assertStringContainsString('Urgente', $html);
        $this->assertStringContainsString('Aprobado', $html);

        $pdf = Pdf::loadHTML($html)->setPaper('letter', 'portrait')->output();

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_it_handles_missing_relations_and_unmapped_values(): void
    {
        $order = new ServiceOrder([
            'order_number' => 'ORD-2026-0002',
            'status' => 'custom_status',
            'priority' => 'custom_priority',
        ]);
        $order->setRelation('customer', null);
        $order->setRelation('technician', null);

        $asset = new ServiceOrderAsset([
            'status' => 'custom_asset_status',
            'accessories' => 'not-an-array',
        ]);
        $asset->setRelation('customerAsset', null);
        $asset->setRelation('diagnostic', null);
        $order->setRelation('assets', collect([$asset]));

        $html = view('pdf.service-order', [
            'order' => $order,
            'labels' => [],
        ])->render();

        $this->assertStringContainsString('Sin cliente', $html);
        $this->assertStringContainsString('Sin técnico asignado', $html);
        $this->assertStringContainsString('Sin diagnóstico registrado', $html);
        $this->assertStringContainsString('Sin pruebas registradas', $html);
        $this->assertStringContainsString('custom_status', $html);
        $this->assertStringContainsString('custom_asset_status', $html);
        $this->assertStringContainsString('—</td>', $html);

        $order->setRelation('assets', collect());
        $emptyOrderHtml = view('pdf.service-order', [
            'order' => $order,
            'labels' => [],
        ])->render();

        $this->assertStringContainsString('Sin equipos vinculados', $emptyOrderHtml);
    }
}
