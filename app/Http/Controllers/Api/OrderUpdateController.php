<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceOrder;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrderUpdateController extends Controller
{
    private const RELATIONS = [
        'customer',
        'technician',
        'assets.customerAsset',
        'assets.diagnostic.tests',
    ];

    private const RECEPTION_FIELDS = [
        'status', 'reported_problem', 'requested_service', 'physical_condition', 'reception_notes',
    ];

    private const DIAGNOSTIC_FIELDS = [
        'diagnosis_text', 'result_code', 'severity', 'cause_type', 'cause_text',
        'recommended_solution', 'risks_notes',
    ];

    private const TEST_FIELDS = ['test_name', 'tool_used', 'result', 'status', 'notes', 'performed_at'];

    public function show(ServiceOrder $serviceOrder): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => $serviceOrder->load(self::RELATIONS),
        ]);
    }

    public function update(Request $request, ServiceOrder $serviceOrder): JsonResponse
    {
        abort_if($serviceOrder->isLocked(), 422, 'La orden ya fue entregada y no puede modificarse.');
        $data = $request->validate([
            // ---- service_orders (UPDATE) ----
            'order'               => ['required', 'array'],
            'order.technician_id' => ['required', 'exists:users,id'],
            'order.service_type'  => ['required', 'string', 'max:30'],
            'order.priority'      => ['required', Rule::in(['normal', 'urgent', 'high'])],
            'order.status'        => ['required', Rule::in(['received', 'in_progress', 'completed', 'delivered'])],
            'order.promised_at'   => ['nullable', 'date', 'after_or_equal:' . $serviceOrder->received_at],
            'order.subtotal'      => ['required', 'numeric', 'min:0'],
            'order.tax_amount'    => ['required', 'numeric', 'min:0'],
            'order.total'         => ['required', 'numeric', 'min:0'],
            'order.amount_paid'   => [
                'required', 'numeric', 'min:0',

                function (string $attribute, mixed $value, Closure $fail) use ($request) {
                    $total = (float) $request->input('order.subtotal') + (float) $request->input('order.tax_amount');

                    if (round((float) $value, 2) > round($total, 2)) {
                        $fail('El monto pagado no puede exceder el total.');
                    }
                },
            ],
            'order.balance_due'   => ['required', 'numeric', 'min:0'],
            'order.warranty_days' => ['required', 'integer', 'min:0', 'max:65535'],

            // ---- service_order_assets (UPDATE) ----
            'assets' => ['required', 'array', 'min:1'],
            'assets.*.id' => [
                'nullable',
                Rule::exists('service_order_assets', 'id')->where('service_order_id', $serviceOrder->id),
            ],
            'assets.*.customer_asset_id' => [
                'required_without:assets.*.id',
                'nullable',
                Rule::exists('customer_assets', 'id')->where('customer_id', $serviceOrder->customer_id),
            ],
            'assets.*.status'             => ['required', 'string', 'max:30'],
            'assets.*.reported_problem'   => ['nullable', 'string'],
            'assets.*.requested_service'  => ['nullable', 'string'],
            'assets.*.physical_condition' => ['nullable', 'string'],
            'assets.*.reception_notes'    => ['nullable', 'string'],
            'assets.*.accessories'        => ['nullable', 'array'],
            'assets.*.accessories.*'      => ['string', 'max:100'],

            // ---- service_order_diagnostics (UPDATE)----
            'assets.*.diagnostic'                       => ['nullable', 'array', 'required_with:assets.*.tests'],
            'assets.*.diagnostic.diagnosis_text'        => ['required_with:assets.*.diagnostic', 'string'],
            'assets.*.diagnostic.result_code'           => ['required_with:assets.*.diagnostic', 'string', 'max:40'],
            'assets.*.diagnostic.severity'              => ['nullable', Rule::in(['baja', 'media', 'alta'])],
            'assets.*.diagnostic.cause_type'            => ['nullable', 'string', 'max:20'],
            'assets.*.diagnostic.cause_text'            => ['nullable', 'string'],
            'assets.*.diagnostic.affected_components'   => ['nullable', 'array'],
            'assets.*.diagnostic.affected_components.*' => ['string', 'max:100'],
            'assets.*.diagnostic.recommended_solution'  => ['nullable', 'string'],
            'assets.*.diagnostic.risks_notes'           => ['nullable', 'string'],
            'assets.*.diagnostic.diagnosed_at'          => ['nullable', 'date'],

            // ---- diagnostic_tests ----
            'assets.*.tests'                => ['nullable', 'array'],
            'assets.*.tests.*.test_name'    => ['required', 'string', 'max:120'],
            'assets.*.tests.*.tool_used'    => ['nullable', 'string', 'max:120'],
            'assets.*.tests.*.result'       => ['required', 'string'],
            'assets.*.tests.*.status'       => ['nullable', 'string', 'max:20'],
            'assets.*.tests.*.notes'        => ['nullable', 'string'],
            'assets.*.tests.*.performed_at' => ['nullable', 'date'],
        ], [], [
            'order.technician_id'                => 'técnico',
            'order.service_type'                 => 'tipo de servicio',
            'order.priority'                     => 'prioridad',
            'order.status'                       => 'estatus',
            'order.promised_at'                  => 'fecha promesa',
            'order.amount_paid'                  => 'monto pagado',
            'order.warranty_days'                => 'días de garantía',
            'assets.*.status'                    => 'estatus del equipo',
            'assets.*.diagnostic'                => 'diagnóstico',
            'assets.*.diagnostic.diagnosis_text' => 'diagnóstico',
            'assets.*.diagnostic.result_code'    => 'resultado del diagnóstico',
            'assets.*.tests.*.test_name'         => 'nombre de la prueba',
            'assets.*.tests.*.result'            => 'resultado de la prueba',
        ]);

        DB::transaction(function () use ($data, $serviceOrder) {
            $serviceOrder->update($this->withTotals($data['order']));

            foreach ($data['assets'] as $item) {
                $this->saveAsset($serviceOrder, $item);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Orden de servicio actualizada exitosamente.',
            'data'    => $serviceOrder->load(self::RELATIONS),
        ]);
    }

    private function saveAsset(ServiceOrder $order, array $item): void
    {
        $reception = Arr::only($item, self::RECEPTION_FIELDS) + ['accessories' => $item['accessories'] ?? []];

        $orderAsset = isset($item['id'])
            ? tap($order->assets()->findOrFail($item['id']))->update($reception)
            : $order->assets()->create($reception + [
                'customer_asset_id' => $item['customer_asset_id'],
                'received_at'       => $order->received_at,
            ]);

        if (empty($item['diagnostic'])) {
            return;
        }

        $data = $item['diagnostic'];

        $diagnostic = $orderAsset->diagnostic()->firstOrNew([], ['technician_id' => $order->technician_id]);
        $diagnostic->fill(Arr::only($data, self::DIAGNOSTIC_FIELDS) + [
            'affected_components' => $data['affected_components'] ?? [],
            'diagnosed_at'        => $data['diagnosed_at'] ?? now(),
        ])->save();

        foreach ($item['tests'] ?? [] as $test) {
            $diagnostic->tests()->create($this->testAttributes($test));
        }
    }

    private function testAttributes(array $test): array
    {
        $test['performed_at'] ??= now();

        return array_filter(Arr::only($test, self::TEST_FIELDS), fn ($value) => $value !== null);
    }

    private function withTotals(array $order): array
    {
        $total = round((float) $order['subtotal'] + (float) $order['tax_amount'], 2);
        $paid  = (float) $order['amount_paid'];

        return array_merge($order, [
            'amount_paid' => $paid,
            'total'       => $total,
            'balance_due' => round($total - $paid, 2),
        ]);
    }
}