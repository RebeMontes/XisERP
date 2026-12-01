<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServiceOrderReceptionController extends Controller
{
    private const DIAGNOSTIC_FIELDS = [
        'diagnosis_text', 'result_code', 'severity', 'cause_type', 'cause_text',
        'recommended_solution', 'risks_notes',
    ];

    public function show(ServiceOrder $serviceOrder): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $serviceOrder->fresh()->load([
                'customer',
                'technician',
                'assets.customerAsset',
                'assets.diagnostic',
            ]),
        ]);
    }

    /**
     * Guarda en una sola transacción la recepción de los equipos de la orden
     * (service_order_assets) y su diagnóstico técnico (service_order_diagnostics).
     *
     * - Fila con `id`: actualiza la recepción existente.
     * - Fila sin `id`: agrega otro equipo del cliente a la orden.
     * - `diagnostic` (opcional): un diagnóstico por equipo (se crea o se actualiza).
     */
    public function save(Request $request, ServiceOrder $serviceOrder): JsonResponse
    {
        $validated = $request->validate($this->rules($serviceOrder));

        DB::transaction(function () use ($validated, $serviceOrder) {
            foreach ($validated['assets'] as $item) {
                $reception = Arr::only($item, [
                    'reported_problem', 'requested_service', 'physical_condition', 'reception_notes',
                ]);
                $reception['accessories'] = $item['accessories'] ?? [];

                // received_at y status son NOT NULL: solo se actualizan si llegan con valor
                if (!empty($item['received_at'])) {
                    $reception['received_at'] = $item['received_at'];
                }
                if (!empty($item['status'])) {
                    $reception['status'] = $item['status'];
                }

                if (!empty($item['id'])) {
                    $orderAsset = $serviceOrder->assets()->findOrFail($item['id']);
                    $orderAsset->update($reception);
                } else {
                    $orderAsset = $serviceOrder->assets()->create($reception + [
                        'customer_asset_id' => $item['customer_asset_id'],
                        'received_at'       => $serviceOrder->received_at,
                        'status'            => 'received',
                    ]);
                }

                if (!empty($item['diagnostic'])) {
                    $diagnostic = $item['diagnostic'];

                    // hasOne + updateOrCreate: garantiza un solo diagnóstico por equipo
                    $orderAsset->diagnostic()->updateOrCreate([], Arr::only($diagnostic, self::DIAGNOSTIC_FIELDS) + [
                        'technician_id'       => $diagnostic['technician_id'] ?? $serviceOrder->technician_id ?? auth()->id(),
                        'affected_components' => $diagnostic['affected_components'] ?? [],
                        'diagnosed_at'        => $diagnostic['diagnosed_at'] ?? now(),
                    ]);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Recepción y diagnóstico guardados exitosamente.',
            'data'    => $serviceOrder->fresh()->load(['customer', 'technician', 'assets.customerAsset', 'assets.diagnostic']),
        ]);
    }

    private function rules(ServiceOrder $serviceOrder): array
    {
        return [
            'assets' => ['required', 'array', 'min:1'],

            // Equipo: fila existente de la orden, o un equipo del mismo cliente
            'assets.*.id' => [
                'nullable',
                Rule::exists('service_order_assets', 'id')->where('service_order_id', $serviceOrder->id),
            ],
            'assets.*.customer_asset_id' => [
                'required_without:assets.*.id',
                'nullable',
                Rule::exists('customer_assets', 'id')->where('customer_id', $serviceOrder->customer_id),
            ],

            // Recepción (service_order_assets)
            'assets.*.received_at'        => ['required', 'date'],
            'assets.*.status'             => ['required', 'string', 'max:30'],
            'assets.*.reported_problem'   => ['required', 'string'],
            'assets.*.requested_service'  => ['nullable', 'string'],
            'assets.*.physical_condition' => ['nullable', 'string'],
            'assets.*.reception_notes'    => ['nullable', 'string'],
            'assets.*.accessories'        => ['nullable', 'array'],
            'assets.*.accessories.*'      => ['string', 'max:100'],

            // Diagnóstico (service_order_diagnostics)
            'assets.*.diagnostic'                      => ['nullable', 'array'],
            'assets.*.diagnostic.technician_id'        => ['nullable', 'exists:users,id'],
            'assets.*.diagnostic.diagnosis_text'       => ['required_with:assets.*.diagnostic', 'string'],
            'assets.*.diagnostic.result_code'          => ['required_with:assets.*.diagnostic', 'string', 'max:40'],
            'assets.*.diagnostic.severity'             => ['nullable', 'string', 'max:20'],
            'assets.*.diagnostic.cause_type'           => ['nullable', 'string', 'max:20'],
            'assets.*.diagnostic.cause_text'           => ['nullable', 'string'],
            'assets.*.diagnostic.affected_components'  => ['nullable', 'array'],
            'assets.*.diagnostic.affected_components.*' => ['string', 'max:100'],
            'assets.*.diagnostic.recommended_solution' => ['nullable', 'string'],
            'assets.*.diagnostic.risks_notes'          => ['nullable', 'string'],
            'assets.*.diagnostic.diagnosed_at'         => ['nullable', 'date'],
        ];
    }
}