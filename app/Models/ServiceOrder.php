<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceOrder extends Model
{
    protected $table = 'service_orders';
    protected $guarded = [
        'id',
        'created_at',
        'updated_at'
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assets()
    {
        return $this->hasMany(ServiceOrderAsset::class, 'service_order_id');
    }

    public function items()
    {
        return $this->hasMany(ServiceOrderItem::class, 'service_order_id');
    }

    public function licenses()
    {
        return $this->hasMany(License::class, 'service_order_id');
    }

    public function licenseRenewals()
    {
        return $this->hasMany(LicenseRenewal::class, 'service_order_id');
    }

    //Función para verificar si la orden de servicio está bloqueada (entregada)
    public function isLocked()
    {
        return $this->status === 'delivered';
    }
}
