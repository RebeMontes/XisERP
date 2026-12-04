<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerAsset;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceOrderController extends Controller
{
    private const SEQUENCE = 'service_order';

    private const SORTABLE = [
        'id', 'order_number', 'service_type', 'priority', 'status',
        'received_at', 'promised_at', 'total', 'warranty_days', 'created_at', 'updated_at',
    ];

    private const NEW_ASSET_FIELDS = [
        'product_id', 'category_id', 'subcategory_id', 'asset_type', 'name', 'brand_id',
        'model', 'serial_number', 'imei', 'internal_code', 'location',
        'purchase_date', 'installation_date', 'service_start_date', 'service_end_date',
        'status', 'notes',
    ];

    /**
     * Listado paginado con búsqueda, filtro por estatus y ordenamiento.
     */
    public function index(Request $request): JsonResponse
    {
        $query = ServiceOrder::with(['customer', 'technician', 'assets.customerAsset'])
            ->select('service_orders.*');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('service_type', 'like', "%{$search}%")
                    ->orWhere('priority', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($c) use ($search) {
                        $c->where('legal_name', 'like', "%{$search}%")
                            ->orWhere('trade_name', 'like', "%{$search}%")
                            ->orWhere('taxid', 'like', "%{$search}%");
                    });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $sortBy = in_array($request->input('sortBy'), self::SORTABLE, true)
            ? $request->input('sortBy')
            : 'order_number';
        $descending = $request->input('descending') === 'true' || $request->input('sortOrder') === 'desc';
        $query->orderBy($sortBy, $descending ? 'desc' : 'asc');

        $perPage = (int) $request->input('perPage', 10);

        if ($perPage === -1) {
            $orders = $query->get();

            return response()->json([
                'success' => true,
                'data' => $orders,
                'meta' => [
                    'total' => $orders->count(),
                    'current_page' => 1,
                    'per_page' => $orders->count(),
                    'last_page' => 1,
                ],
            ]);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /**
     * Registra la orden, el activo del cliente y el vínculo orden-equipo en una sola transacción.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->orderRules() + $this->assetRules($request));

        $order = DB::transaction(function () use ($validated) {
            $order = ServiceOrder::create(
                $this->withTotals(Arr::except($validated, 'assets')) + [
                    'order_number' => $this->reserveFolio(),
                    'created_by'   => auth()->id(),
                ]
            );

            foreach ($validated['assets'] as $item) {
                $customerAssetId = $item['customer_asset_id']
                    ?? CustomerAsset::create(
                        Arr::only($item['new_asset'], self::NEW_ASSET_FIELDS)
                        + ['customer_id' => $validated['customer_id']]
                    )->id;

                // Solo el vínculo orden-equipo, el detalle de recepción se captura en otra vista
                ServiceOrderAsset::create([
                    'service_order_id'  => $order->id,
                    'customer_asset_id' => $customerAssetId,
                    'received_at'       => $validated['received_at'],
                    'status'            => 'received',
                ]);
            }

            return $order;
        });

        return response()->json([
            'success' => true,
            'message' => 'Orden de servicio y equipos registrados exitosamente.',
            'data'    => $order->load(['customer', 'technician', 'assets.customerAsset']),
        ], 201);
    }

    public function show(ServiceOrder $serviceOrder): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $serviceOrder->load(['customer', 'technician', 'assets.customerAsset']),
        ]);
    }

    /**
     * Actualiza los datos de la orden (los equipos no se modifican aquí).
     */
    public function update(Request $request, ServiceOrder $serviceOrder): JsonResponse
    {
        $validated = $request->validate($this->orderRules());

        $serviceOrder->update($this->withTotals($validated));

        return response()->json([
            'success' => true,
            'message' => 'Orden de servicio actualizada exitosamente.',
            'data'    => $serviceOrder->fresh()->load(['customer', 'technician']),
        ]);
    }

    public function destroy(ServiceOrder $serviceOrder): JsonResponse
    {
        DB::transaction(function () use ($serviceOrder) {
            // Eliminar todos los registros relacionados con la orden de servicio(temporalmente, hasta que se implemente la eliminación en cascada en la base de datos)
            $serviceOrderId = $serviceOrder->id;
            $assetIds = DB::table('service_order_assets')
                ->where('service_order_id', $serviceOrderId)
                ->select('id');
            $diagnosticIds = DB::table('service_order_diagnostics')
                ->whereIn('service_order_asset_id', $assetIds)
                ->select('id');
            $serviceOrderItemIds = DB::table('service_order_items')
                ->where('service_order_id', $serviceOrderId)
                ->select('id');
            $purchaseIds = DB::table('purchases')
                ->where('service_order_id', $serviceOrderId)
                ->select('id');
            $purchaseItemIds = DB::table('purchase_items')
                ->whereIn('purchase_id', $purchaseIds)
                ->orWhereIn('service_order_item_id', $serviceOrderItemIds)
                ->orWhereIn('service_order_asset_id', $assetIds)
                ->select('id');
            $licenseIds = DB::table('licenses')
                ->where('service_order_id', $serviceOrderId)
                ->select('id');

            DB::table('diagnostic_tests')
                ->whereIn('service_order_diagnostic_id', $diagnosticIds)
                ->delete();
            DB::table('service_order_diagnostics')
                ->whereIn('service_order_asset_id', $assetIds)
                ->delete();

            DB::table('asset_components')
                ->where('service_order_id', $serviceOrderId)
                ->orWhereIn('purchase_item_id', $purchaseItemIds)
                ->delete();
            DB::table('purchase_tracking_events')
                ->whereIn('purchase_id', $purchaseIds)
                ->delete();
            DB::table('inventory_movements')
                ->where('service_order_id', $serviceOrderId)
                ->orWhereIn('purchase_id', $purchaseIds)
                ->delete();
            DB::table('purchase_items')
                ->whereIn('purchase_id', $purchaseIds)
                ->orWhereIn('service_order_item_id', $serviceOrderItemIds)
                ->orWhereIn('service_order_asset_id', $assetIds)
                ->delete();
            DB::table('service_order_items')
                ->where('service_order_id', $serviceOrderId)
                ->delete();

            DB::table('work_activities')
                ->whereIn('service_order_asset_id', $assetIds)
                ->delete();
            DB::table('final_tests')
                ->whereIn('service_order_asset_id', $assetIds)
                ->delete();
            DB::table('service_order_evidences')
                ->where('service_order_id', $serviceOrderId)
                ->delete();
            DB::table('service_order_backups')
                ->where('service_order_id', $serviceOrderId)
                ->delete();

            DB::table('license_renewals')
                ->where('service_order_id', $serviceOrderId)
                ->orWhereIn('license_id', $licenseIds)
                ->delete();
            DB::table('licenses')
                ->where('service_order_id', $serviceOrderId)
                ->delete();

            DB::table('service_order_authorizations')
                ->where('service_order_id', $serviceOrderId)
                ->delete();
            DB::table('service_order_status_history')
                ->where('service_order_id', $serviceOrderId)
                ->delete();
            DB::table('service_visits')
                ->where('service_order_id', $serviceOrderId)
                ->delete();
            DB::table('service_order_deliveries')
                ->where('service_order_id', $serviceOrderId)
                ->delete();
            DB::table('payments')
                ->where('service_order_id', $serviceOrderId)
                ->delete();
            DB::table('used_equipment_purchases')
                ->where('service_order_id', $serviceOrderId)
                ->delete();
            DB::table('purchases')
                ->where('service_order_id', $serviceOrderId)
                ->delete();

            $serviceOrder->assets()->delete();
            $serviceOrder->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Orden de servicio eliminada exitosamente.',
        ]);
    }
    public function getNextFolio(): JsonResponse
    {
        $year = (int) date('Y');
        $last = DB::table('folio_sequences')
            ->where('sequence_type', self::SEQUENCE)
            ->where('year', $year)
            ->value('last_number');

        return response()->json([
            'success' => true,
            'folio' => $this->formatFolio($year, ($last ?? 0) + 1),
        ]);
    }

    private function orderRules(): array
    {
        return [
            'customer_id'   => ['required', 'exists:customers,id'],
            'technician_id' => ['nullable', 'exists:users,id'],
            'service_type'  => ['required', 'string', 'max:30'],
            'priority'      => ['required', 'string', 'max:20'],
            'status'        => ['required', 'string', 'max:30'],
            'received_at'   => ['required', 'date'],
            'promised_at'   => ['nullable', 'date', 'after_or_equal:received_at'],
            'subtotal'      => ['required', 'numeric', 'min:0'],
            'tax_amount'    => ['required', 'numeric', 'min:0'],
            'amount_paid'   => ['nullable', 'numeric', 'min:0'],
            'warranty_days' => ['required', 'integer', 'min:0', 'max:65535'],
        ];
    }

    private function assetRules(Request $request): array
    {
        return [
            'assets' => ['required', 'array', 'min:1'],

            // Equipo existente del cliente, o uno nuevo: uno u otro
            'assets.*.customer_asset_id' => [
                'required_without:assets.*.new_asset',
                'nullable',
                Rule::exists('customer_assets', 'id')->where('customer_id', $request->input('customer_id')),
            ],
            'assets.*.new_asset' => ['required_without:assets.*.customer_asset_id', 'nullable', 'array'],

            // Campos de customer_assets
            'assets.*.new_asset.name'               => ['required_with:assets.*.new_asset', 'string', 'max:150'],
            'assets.*.new_asset.asset_type'         => ['required_with:assets.*.new_asset', 'string', 'max:30'],
            'assets.*.new_asset.product_id'         => ['nullable', 'exists:products,id'],
            'assets.*.new_asset.category_id'        => ['nullable', 'exists:categories,id'],
            'assets.*.new_asset.subcategory_id'     => ['nullable', 'exists:subcategories,id'],
            'assets.*.new_asset.brand_id'           => ['nullable', 'exists:brands,id'],
            'assets.*.new_asset.model'              => ['nullable', 'string', 'max:100'],
            'assets.*.new_asset.serial_number'      => ['nullable', 'string', 'max:100'],
            'assets.*.new_asset.imei'               => ['nullable', 'string', 'max:20'],
            'assets.*.new_asset.internal_code'      => ['nullable', 'string', 'max:50', 'unique:customer_assets,internal_code'],
            'assets.*.new_asset.location'           => ['nullable', 'string', 'max:150'],
            'assets.*.new_asset.purchase_date'      => ['nullable', 'date'],
            'assets.*.new_asset.installation_date'  => ['nullable', 'date'],
            'assets.*.new_asset.service_start_date' => ['nullable', 'date'],
            'assets.*.new_asset.service_end_date'   => ['nullable', 'date', 'after_or_equal:assets.*.new_asset.service_start_date'],
            'assets.*.new_asset.status'             => ['nullable', 'string', 'max:30'],
            'assets.*.new_asset.notes'              => ['nullable', 'string'],
        ];
    }

    private function withTotals(array $data): array
    {
        $data['amount_paid'] = $data['amount_paid'] ?? 0;
        $data['total'] = round($data['subtotal'] + $data['tax_amount'], 2);
        $data['balance_due'] = round($data['total'] - $data['amount_paid'], 2);

        if ($data['balance_due'] < 0) {
            throw ValidationException::withMessages([
                'amount_paid' => 'El monto pagado no puede exceder el total.',
            ]);
        }

        return $data;
    }

    private function reserveFolio(): string
    {
        $year = (int) date('Y');

        $last = DB::table('folio_sequences')
            ->where('sequence_type', self::SEQUENCE)
            ->where('year', $year)
            ->lockForUpdate()
            ->value('last_number');

        $next = ($last ?? 0) + 1;

        DB::table('folio_sequences')->updateOrInsert(
            ['sequence_type' => self::SEQUENCE, 'year' => $year],
            ['last_number' => $next, 'updated_at' => now()]
        );

        return $this->formatFolio($year, $next);
    }

    private function formatFolio(int $year, int $number): string
    {
        return sprintf('ORD-%d-%04d', $year, $number);
    }
}