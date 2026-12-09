<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Customer extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'full_name',
        'avatar_initials',
        'service_area_id',
        'deletion_requested_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'deletion_requested_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class, 'customer_user_id', 'user_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_user_id', 'user_id');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(WalletAccount::class, 'customer_user_id', 'user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'customer_user_id', 'user_id');
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class, 'customer_user_id', 'user_id');
    }

    public function couponUsages(): HasMany
    {
        return $this->hasMany(CouponUsage::class, 'customer_user_id', 'user_id');
    }

    public function rentalLeads(): HasMany
    {
        return $this->hasMany(CarRentalLead::class, 'customer_user_id', 'user_id');
    }

    public function internalNotes(): HasMany
    {
        return $this->hasMany(InternalNote::class, 'notable_id', 'user_id')
            ->where('notable_type', 'customer')
            ->latest('id');
    }
}
