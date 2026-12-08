<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceOrder;
use Barryvdh\DomPDF\Facade\Pdf;

class ServiceOrderPdfController extends Controller
{
    private const LABELS = [
        'priority' => [
            'low' => 'Baja',
            'normal' => 'Normal',
            'urgent' => 'Urgente',
            'high' => 'Alta',
        ],
        'order_status' => [
            'received' => 'Recibida',
            'in_progress' => 'En proceso',
            'completed' => 'Completada',
            'delivered' => 'Entregada',
            'cancelled' => 'Cancelada',
        ],
        'asset_status' => [
            'received' => 'Recibido',
            'in_progress' => 'En servicio',
            'completed' => 'Servicio terminado',
            'ready' => 'Listo para entrega',
            'delivered' => 'Entregado',
            'cancelled' => 'Cancelado',
        ],
        'severity' => [
            'baja' => 'Baja',
            'media' => 'Media',
            'alta' => 'Alta',
            'low' => 'Baja',
            'medium' => 'Media',
            'high' => 'Alta',
        ],
        'result' => [
            'ok' => 'Correcto',
            'success' => 'Correcto',
            'pass' => 'Aprobado',
            'passed' => 'Aprobado',
            'approved' => 'Aprobado',
            'fail' => 'Fallido',
            'failed' => 'Fallido',
            'rejected' => 'Rechazado',
            'error' => 'Error',
            'warning' => 'Advertencia',
            'pending' => 'Pendiente',
            'not_applicable' => 'No aplica',
            'repairable' => 'Reparable',
            'non_repairable' => 'No reparable',
        ],
        'test_status' => [
            'pending' => 'Pendiente',
            'in_progress' => 'En proceso',
            'completed' => 'Completada',
            'passed' => 'Aprobada',
            'failed' => 'Fallida',
            'skipped' => 'Omitida',
        ],
        'cause_type' => [
            'hardware' => 'Hardware',
            'software' => 'Software',
            'configuration' => 'Configuración',
            'user_error' => 'Error de usuario',
            'physical_damage' => 'Daño físico',
            'wear_and_tear' => 'Desgaste',
            'environmental' => 'Ambiental',
            'unknown' => 'Desconocida',
            'wear' => 'Desgaste',
        ],
        'license_status' => [
            'pending'   => 'Pendiente',
            'active'    => 'Activa',
            'expired'   => 'Vencida',
            'suspended' => 'Suspendida',
            'cancelled' => 'Cancelada',
        ],
    ];

    public function show(ServiceOrder $serviceOrder)
    {
        $serviceOrder->load([
            'customer',
            'technician',
            'assets.customerAsset',
            'assets.diagnostic.user',
            'assets.diagnostic.tests',
            'licenses',
            'licenseRenewals.license',
            'licenseRenewals.createdBy',
        ]);

        return Pdf::loadView('pdf.service-order', [
            'order' => $serviceOrder,
            'labels' => self::LABELS,
        ])
            ->setPaper('letter', 'portrait')
            ->download('Orden-' . $serviceOrder->order_number . '.pdf');
    }
}
