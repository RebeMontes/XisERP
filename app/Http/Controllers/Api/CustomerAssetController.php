<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAssetController extends Controller
{
    /**
     * Listado paginado de activos de clientes con búsqueda, filtros y ordenamiento.
     */
    public function index(Request $request): JsonResponse
    {
        $query = CustomerAsset::with(['customers', 'products', 'categories', 'subcategories', 'brands']);

        // Búsqueda por texto en tiempo real
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('asset_type', 'like', "%{$search}%")
                  ->orWhere('model', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%")
                  ->orWhere('imei', 'like', "%{$search}%")
                  ->orWhere('internal_code', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%")
                  ->orWhereHas('customers', function ($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('business_name', 'like', "%{$search}%");
                  });
            });
        }

        // Filtro por Cliente
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        // Filtro por Tipo de activo
        if ($request->filled('asset_type')) {
            $query->where('asset_type', $request->input('asset_type'));
        }

        // Filtro por Estado (Activo / Inactivo)
        if ($request->has('status') && $request->input('status') !== null && $request->input('status') !== '') {
            $status = $request->input('status');
            if ($status === 'active' || $status === '1' || $status === true) {
                $query->where('is_active', true);
            } elseif ($status === 'inactive' || $status === '0' || $status === false) {
                $query->where('is_active', false);
            }
        }

        // Ordenamiento
        $sortBy = $request->input('sortBy', 'name');

        if ($sortBy === 'status') {
            $sortBy = 'is_active';
        }

        $sortOrder = $request->input('descending') === 'true' || $request->input('sortOrder') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = [
            'name',
            'asset_type',
            'brand_id',
            'category_id',
            'subcategory_id',
            'model',
            'serial_number',
            'internal_code',
            'status',
            'is_active',
            'purchase_date',
            'installation_date',
            'service_start_date',
            'service_end_date',
            'created_at',
            'updated_at',
        ];

        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy === 'status' ? 'is_active' : $sortBy, $sortOrder);
        } else {
            $query->orderBy('name', 'asc');
        }

        $perPage = (int) $request->input('perPage', 10);

        if ($perPage === -1) {
            $customerAssets = $query->get();
            return response()->json([
                'success' => true,
                'data' => $customerAssets,
                'meta' => [
                    'total' => $customerAssets->count(),
                    'current_page' => 1,
                    'per_page' => $customerAssets->count(),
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
     * Registrar un nuevo activo de cliente.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id'        => 'required|integer|exists:customers,id',
            'product_id'         => 'nullable|integer|exists:products,id',
            'category_id'        => 'nullable|integer|exists:categories,id',
            'subcategory_id'     => 'nullable|integer|exists:subcategories,id',
            'asset_type'         => 'required|string|max:30',
            'name'               => 'required|string|max:150',
            'brand_id'           => 'nullable|integer|exists:brands,id',
            'model'              => 'nullable|string|max:100',
            'serial_number'      => 'nullable|string|max:100',
            'imei'               => 'nullable|string|max:20',
            'internal_code'      => 'nullable|string|max:50',
            'location'           => 'nullable|string|max:150',
            'purchase_date'      => 'nullable|date',
            'installation_date'  => 'nullable|date',
            'service_start_date' => 'nullable|date',
            'service_end_date'   => 'nullable|date',
            'status'             => 'required|string|max:30',
            'notes'              => 'nullable|string|max:255',
            'is_active'          => 'sometimes|boolean',
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);

        $customerAsset = CustomerAsset::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Activo creado exitosamente.',
            'data' => $customerAsset->load(['customers', 'products', 'categories', 'subcategories', 'brands'])
        ], 201);
    }

    /**
     * Consultar el detalle de un activo específico.
     */
    public function show(CustomerAsset $customerAsset): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $customerAsset->load(['customers', 'products', 'categories', 'subcategories', 'brands']),
        ]);
    }

    /**
     * Actualizar los datos de un activo existente.
     */
    public function update(Request $request, CustomerAsset $customerAsset): JsonResponse
    {
        $validated = $request->validate([
            'customer_id'        => 'required|integer|exists:customers,id',
            'product_id'         => 'nullable|integer|exists:products,id',
            'category_id'        => 'nullable|integer|exists:categories,id',
            'subcategory_id'     => 'nullable|integer|exists:subcategories,id',
            'asset_type'         => 'required|string|max:30',
            'name'               => 'required|string|max:150',
            'brand_id'           => 'nullable|integer|exists:brands,id',
            'model'              => 'nullable|string|max:100',
            'serial_number'      => 'nullable|string|max:100',
            'imei'               => 'nullable|string|max:20',
            'internal_code'      => 'nullable|string|max:50',
            'location'           => 'nullable|string|max:150',
            'purchase_date'      => 'nullable|date',
            'installation_date'  => 'nullable|date',
            'service_start_date' => 'nullable|date',
            'service_end_date'   => 'nullable|date',
            'status'             => 'required|string|max:30',
            'notes'              => 'nullable|string|max:255',
            'is_active'          => 'sometimes|boolean',
        ]);

        if ($request->has('is_active')) {
            $validated['is_active'] = $request->boolean('is_active');
        }

        $customerAsset->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Activo actualizado exitosamente.',
            'data' => $customerAsset->fresh()->load(['customers', 'products', 'categories', 'subcategories', 'brands'])
        ]);
    }

    /**
     * Activar o desactivar el estado del activo.
     */
    public function toggleStatus(CustomerAsset $customerAsset): JsonResponse
    {
        $customerAsset->is_active = !$customerAsset->is_active;
        $customerAsset->save();

        $actionWord = $customerAsset->is_active ? 'activado' : 'desactivado';

        return response()->json([
            'success' => true,
            'message' => "Activo {$actionWord} exitosamente.",
            'data' => $customerAsset->load(['customers', 'products', 'categories', 'subcategories', 'brands'])
        ]);
    }

    /**
     * Eliminar activo de la base de datos.
     */
    public function destroy(CustomerAsset $customerAsset): JsonResponse
    {
        $customerAsset->delete();

        return response()->json([
            'success' => true,
            'message' => 'Activo eliminado exitosamente.',
        ]);
    }
}