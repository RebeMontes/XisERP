<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerAsset;
use App\Models\License;
use App\Models\LicenseRenewal;
use App\Models\ServiceOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LicenseController extends Controller
{
    private const ALLOWED_STATUSES = [
        'pending',
        'active',
        'expired',
        'suspended',
        'cancelled',
    ];

    /**
     * Listado paginado de licencias con búsqueda, filtros y ordenamiento.
     */
    public function index(Request $request): JsonResponse
    {
        $query = License::with(['customer', 'customerAsset', 'product', 'serviceOrder']);

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('product_name', 'like', "%{$search}%")
                    ->orWhere('license_type', 'like', "%{$search}%")
                    ->orWhere('version', 'like', "%{$search}%")
                    ->orWhere('assigned_equipment', 'like', "%{$search}%")
                    ->orWhere('equipment_serial_number', 'like', "%{$search}%")
                    ->orWhere('registration_email', 'like', "%{$search}%")
                    ->orWhere('subscription_number', 'like', "%{$search}%")
                    ->orWhere('license_key_last_five', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        $allowedSorts = [
            'id',
            'customer_id',
            'customer_asset_id',
            'product_id',
            'service_order_id',
            'license_type',
            'product_name',
            'version',
            'assigned_equipment',
            'equipment_serial_number',
            'registration_email',
            'subscription_number',
            'license_key_last_five',
            'management_portal_url',
            'purchase_date',
            'activation_date',
            'expiration_date',
            'notification_days',
            'auto_renewal',
            'renewal_manager',
            'renewal_cost',
            'status',
            'created_at',
            'updated_at',
        ];

        $sortBy = $request->input('sortBy', 'product_name');
        $sortOrder = filter_var($request->input('descending', false), FILTER_VALIDATE_BOOLEAN)
            || $request->input('sortOrder') === 'desc'
            ? 'desc'
            : 'asc';

        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy, $sortOrder);
        } else {
            $query->orderBy('product_name', 'asc');
        }

        $perPage = (int) $request->input('perPage', 10);

        if ($perPage === -1) {
            $licenses = $query->get();

            return response()->json([
                'success' => true,
                'data' => $licenses,
                'meta' => [
                    'total' => $licenses->count(),
                    'current_page' => 1,
                    'per_page' => $licenses->count(),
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
     * Registrar una nueva licencia.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateLicense($request);

        if ($error = $this->validateCustomerRelations($validated)) {
            return $error;
        }

        $rawKey = $validated['license_key'] ?? $validated['encrypted_license_key'] ?? null;
        if (filled($rawKey)) {
            $plainKey = (string) $rawKey;
            $validated['encrypted_license_key'] = Crypt::encryptString($plainKey);
            $validated['license_key_last_five'] = Str::substr($plainKey, -5);
        } else {
            $validated['encrypted_license_key'] = null;
            $validated['license_key_last_five'] = null;
        }
        unset($validated['license_key']);

        $validated['notification_days'] = $validated['notification_days'] ?? 14;
        $validated['auto_renewal'] = isset($validated['auto_renewal']) ? (bool) $validated['auto_renewal'] : false;
        $validated['renewal_cost'] = $validated['renewal_cost'] ?? 0;
        $validated['status'] = $validated['status'] ?? 'pending';
        $validated['user_id'] = auth()->id();

        $license = License::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Licencia creada exitosamente.',
            'data' => $license->load(['customer', 'customerAsset', 'product', 'serviceOrder']),
        ], 201);
    }

    /**
     * Consultar el detalle de una licencia específica.
     */
    public function show(License $license): JsonResponse
    {
        $license->load(['customer', 'customerAsset', 'product', 'serviceOrder']);

        $decryptedKey = null;
        if (!empty($license->encrypted_license_key)) {
            try {
                $decryptedKey = Crypt::decryptString($license->encrypted_license_key);
            } catch (\Throwable) {
                $decryptedKey = null;
            }
        }

        $payload = $license->toArray();
        $payload['decrypted_license_key'] = $decryptedKey;

        return response()->json([
            'success' => true,
            'data' => $payload,
        ]);
    }

    /**
     * Actualizar los datos de una licencia existente.
     */
    public function update(Request $request, License $license): JsonResponse
    {
        $validated = $this->validateLicense($request, $license);

        if ($error = $this->validateCustomerRelations($validated)) {
            return $error;
        }

        $rawKey = $validated['license_key'] ?? $validated['encrypted_license_key'] ?? null;
        if (filled($rawKey)) {
            $plainKey = (string) $rawKey;
            $validated['encrypted_license_key'] = Crypt::encryptString($plainKey);
            $validated['license_key_last_five'] = Str::substr($plainKey, -5);
        } else {
            unset($validated['encrypted_license_key'], $validated['license_key_last_five']);
        }
        unset($validated['license_key']);

        if (array_key_exists('auto_renewal', $validated)) {
            $validated['auto_renewal'] = (bool) $validated['auto_renewal'];
        }

        $license->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Licencia actualizada exitosamente.',
            'data' => $license->fresh()->load(['customer', 'customerAsset', 'product', 'serviceOrder']),
        ]);
    }

    /**
     * Renovar una licencia: guarda el historial en license_renewals y actualiza la licencia vigente.
     */
    public function renew(Request $request, License $license): JsonResponse
    {
        $data = $request->validate([
            'new_expiration_date' => ['required', 'date'],
            'new_activation_date' => ['nullable', 'date'],
            'renewal_cost'        => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'new_license_key'     => ['nullable', 'string'],
            'notes'               => ['nullable', 'string', 'max:65535'],
            'service_order_id'    => [
                'required',
                'integer',
                Rule::exists('service_orders', 'id')->where('customer_id', $license->customer_id),
            ],
        ], [], [
            'new_expiration_date' => 'nueva vigencia',
            'new_activation_date' => 'nueva fecha de activación',
            'renewal_cost'        => 'costo de renovación',
            'service_order_id'    => 'orden de servicio',
        ]);

        //Cerrar orden de servicio si ya fue entregada, no se permite renovar licencia
        //Sujeto a cambios
        if (! empty($data['service_order_id'])
            && ServiceOrder::whereKey($data['service_order_id'])->where('status', 'delivered')->exists()) {
                throw ValidationException::withMessages([
                    'service_order_id' => 'La orden ya fue entregada y no admite renovaciones.',
                ]);
            }

        if ($license->expiration_date
            && Carbon::parse($data['new_expiration_date'])->lte(Carbon::parse($license->expiration_date))) {
            throw ValidationException::withMessages([
                'new_expiration_date' => 'La nueva vigencia debe ser posterior a la vigencia actual.',
            ]);
        }

        DB::transaction(function () use ($data, $license) {
            $renewal = [
                'license_id'               => $license->id,
                'service_order_id'         => $data['service_order_id'] ?? null,
                'previous_expiration_date' => $license->expiration_date,
                'new_activation_date'      => $data['new_activation_date'] ?? null,
                'new_expiration_date'      => $data['new_expiration_date'],
                'renewal_cost'             => $data['renewal_cost'],
                'renewed_at'               => now(), // la columna no tiene default
                'created_by'               => auth()->id(),
                'notes'                    => $data['notes'] ?? null,
            ];

            $changes = [
                'activation_date' => $data['new_activation_date'] ?? $license->activation_date ?? now(),
                'expiration_date' => $data['new_expiration_date'],
                'status'          => 'active',
            ];

            if (filled($data['new_license_key'] ?? null)) {
                $plainKey = (string) $data['new_license_key'];
                $encrypted = Crypt::encryptString($plainKey);
                $lastFive = Str::substr($plainKey, -5);

                $renewal['new_encrypted_license_key'] = $encrypted;
                $renewal['new_license_key_last_five'] = $lastFive;

                $changes['encrypted_license_key'] = $encrypted;
                $changes['license_key_last_five'] = $lastFive;
            }

            LicenseRenewal::create($renewal);
            $license->update($changes);
        });

        return response()->json([
            'success' => true,
            'message' => 'Licencia renovada exitosamente.',
            'data'    => $license->fresh()->load(['customer', 'customerAsset', 'product', 'serviceOrder', 'renewals']),
        ]);
    }

    /**
     * Eliminar licencia de la base de datos.
     */
    public function destroy(License $license): JsonResponse
    {
        $license->delete();

        return response()->json([
            'success' => true,
            'message' => 'Licencia eliminada exitosamente.',
        ]);
    }

    private function validateLicense(Request $request, ?License $license = null): array
    {
        $status = $request->input('status', $license?->status ?? 'pending');
        $isActive = $status === 'active';

        $activationRules = ['nullable', 'date'];
        $expirationRules = ['nullable', 'date'];

        if ($isActive) {
            $activationRules = ['required', 'date'];
            $expirationRules = ['required', 'date', 'after_or_equal:activation_date'];
        } else {
            $expirationRules[] = 'after_or_equal:activation_date';
        }

        return $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'customer_asset_id' => ['nullable', 'integer', 'exists:customer_assets,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'service_order_id' => ['nullable', 'integer', 'exists:service_orders,id'],
            'license_type' => ['nullable', 'string', 'max:50'],
            'product_name' => ['required', 'string', 'max:200'],
            'version' => ['nullable', 'string', 'max:50'],
            'assigned_equipment' => ['nullable', 'string', 'max:200'],
            'equipment_serial_number' => ['nullable', 'string', 'max:100'],
            'registration_email' => ['nullable', 'string', 'email', 'max:254'],
            'subscription_number' => ['nullable', 'string', 'max:100'],
            'license_key' => ['nullable', 'string'],
            'encrypted_license_key' => ['nullable', 'string'],
            'license_key_last_five' => ['nullable', 'string', 'max:5'],
            'management_portal_url' => ['nullable', 'string', 'max:2048'],
            'purchase_date' => ['nullable', 'date'],
            'activation_date' => $activationRules,
            'expiration_date' => $expirationRules,
            'notification_days' => ['required', 'integer', 'min:0', 'max:65535'],
            'auto_renewal' => ['required', 'boolean'],
            'renewal_manager' => ['nullable', 'string', 'max:150'],
            'renewal_cost' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'status' => ['required', 'string', 'max:30', Rule::in(self::ALLOWED_STATUSES)],
            'notes' => ['nullable', 'string', 'max:65535'],
        ]);
    }

    private function validateCustomerRelations(array $validated): ?JsonResponse
    {
        if (!empty($validated['customer_asset_id'])) {
            $customerAsset = CustomerAsset::find($validated['customer_asset_id']);
            if (!$customerAsset || (int) $customerAsset->customer_id !== (int) $validated['customer_id']) {
                return response()->json([
                    'success' => false,
                    'message' => 'El activo del cliente no pertenece al cliente seleccionado.',
                ], 422);
            }
        }

        if (!empty($validated['service_order_id'])) {
            $serviceOrder = ServiceOrder::find($validated['service_order_id']);
            if (!$serviceOrder || (int) $serviceOrder->customer_id !== (int) $validated['customer_id']) {
                return response()->json([
                    'success' => false,
                    'message' => 'La orden de servicio no pertenece al cliente seleccionado.',
                ], 422);
            }
        }

        return null;
    }
}