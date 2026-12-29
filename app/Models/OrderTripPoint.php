<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Permanent archive of where a captain started, ended or handed over an order.
 */
class OrderTripPoint extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
