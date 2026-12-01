<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    /**
     * Listado paginado de proveedores con búsqueda, filtros y ordenamiento.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Supplier::query();

        // Búsqueda por texto en tiempo real
        if ($search = $request->input('search')) {
            $search = trim($search);
            $query->where(function ($q) use ($search) {
                $q->where('legal_name', 'like', "%{$search}%")
                  ->orWhere('trade_name', 'like', "%{$search}%")
                  ->orWhere('tax_id', 'like', "%{$search}%")
                  ->orWhere('contact_name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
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
        $sortBy = $request->input('sortBy', 'legal_name');

        if ($sortBy === 'status') {
            $sortBy = 'is_active';
        } elseif ($sortBy === 'supplier') {
            $sortBy = 'legal_name';
        } elseif ($sortBy === 'contact') {
            $sortBy = 'contact_name';
        } elseif ($sortBy === 'payment') {
            $sortBy = 'payment_terms';
        }

        $sortOrder = $request->input('descending') === 'true' || $request->input('sortOrder') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = [
            'tax_id',
            'legal_name',
            'trade_name',
            'contact_name',
            'phone',
            'whatsapp',
            'email',
            'address',
            'payment_terms',
            'notes',
            'is_active',
        ];

        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortOrder);
        } else {
            $query->orderBy('legal_name', 'asc');
        }

        $perPage = (int) $request->input('perPage', 10);

        if ($perPage === -1) {
            $suppliers = $query->get();
            return response()->json([
                'success' => true,
                'data' => $suppliers,
                'meta' => [
                    'total' => $suppliers->count(),
                    'current_page' => 1,
                    'per_page' => $suppliers->count(),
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
     * Registrar un nuevo proveedor.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'requires_tax_invoice' => 'sometimes|boolean',
            'tax_id'               => 'nullable|string|max:13|required_if:requires_tax_invoice,true,1',
            'legal_name'           => 'required|string|max:200',
            'trade_name'           => 'nullable|string|max:150',
            'contact_name'         => 'nullable|string|max:150',
            'phone'                => 'nullable|string|max:20|required_without_all:whatsapp,email',
            'whatsapp'             => 'nullable|string|max:20|required_without_all:phone,email',
            'email'                => 'nullable|email|max:254|required_without_all:phone,whatsapp',
            'address'              => 'nullable|string',
            'payment_terms'        => 'nullable|string|max:100',
            'notes'                => 'nullable|string',
            'is_active'            => 'sometimes|boolean',
        ], [
            'tax_id.required_if'            => 'El RFC / Tax ID es obligatorio para compras fiscales.',
            'phone.required_without_all'    => 'Se requiere al menos un medio de contacto (teléfono, WhatsApp o correo).',
            'whatsapp.required_without_all' => 'Se requiere al menos un medio de contacto (teléfono, WhatsApp o correo).',
            'email.required_without_all'    => 'Se requiere al menos un medio de contacto (teléfono, WhatsApp o correo).',
        ]);

        unset($validated['requires_tax_invoice']);
        $validated['is_active'] = $request->boolean('is_active', true);

        $supplier = Supplier::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Proveedor creado exitosamente.',
            'data' => $supplier,
        ], 201);
    }

    /**
     * Consultar el detalle de un proveedor específico.
     */
    public function show(Supplier $supplier): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $supplier,
        ]);
    }

    /**
     * Actualizar los datos de un proveedor existente.
     */
    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'requires_tax_invoice' => 'sometimes|boolean',
            'tax_id'               => 'nullable|string|max:13|required_if:requires_tax_invoice,true,1',
            'legal_name'           => 'required|string|max:200',
            'trade_name'           => 'nullable|string|max:150',
            'contact_name'         => 'nullable|string|max:150',
            'phone'                => 'nullable|string|max:20|required_without_all:whatsapp,email',
            'whatsapp'             => 'nullable|string|max:20|required_without_all:phone,email',
            'email'                => 'nullable|email|max:254|required_without_all:phone,whatsapp',
            'address'              => 'nullable|string',
            'payment_terms'        => 'nullable|string|max:100',
            'notes'                => 'nullable|string',
            'is_active'            => 'sometimes|boolean',
        ], [
            'tax_id.required_if'            => 'El RFC / Tax ID es obligatorio para compras fiscales.',
            'phone.required_without_all'    => 'Se requiere al menos un medio de contacto (teléfono, WhatsApp o correo).',
            'whatsapp.required_without_all' => 'Se requiere al menos un medio de contacto (teléfono, WhatsApp o correo).',
            'email.required_without_all'    => 'Se requiere al menos un medio de contacto (teléfono, WhatsApp o correo).',
        ]);

        unset($validated['requires_tax_invoice']);
        if ($request->has('is_active')) {
            $validated['is_active'] = $request->boolean('is_active');
        }

        $supplier->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Proveedor actualizado exitosamente.',
            'data' => $supplier->fresh(),
        ]);
    }

    /**
     * Activar o desactivar el estado del proveedor.
     */
    public function toggleStatus(Supplier $supplier): JsonResponse
    {
        $supplier->is_active = !$supplier->is_active;
        $supplier->save();

        $actionWord = $supplier->is_active ? 'activado' : 'desactivado';

        return response()->json([
            'success' => true,
            'message' => "Proveedor {$actionWord} exitosamente.",
            'data' => $supplier,
        ]);
    }

    /**
     * Eliminar proveedor de la base de datos.
     */
    public function destroy(Supplier $supplier): JsonResponse
    {
        $supplier->delete();

        return response()->json([
            'success' => true,
            'message' => 'Proveedor eliminado exitosamente.',
        ]);
    }
}