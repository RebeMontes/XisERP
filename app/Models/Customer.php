<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $table = 'customers';
    
    protected $guarded = [
        'id',
        'created_at',
        'updated_at'
    ];

    function user()
    {
        return $this->belongsTo(User::class);
    }

    function customerAssets()
    {
        return $this->hasMany(CustomerAsset::class, 'customer_id');
    }

    function serviceOrders()
    {
        return $this->hasMany(ServiceOrder::class, 'customer_id');
    }
}
