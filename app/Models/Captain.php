<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Captain extends Model
{
    public const TYPE_COMPANY = 'company';
    public const TYPE_INDEPENDENT = 'independent';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'full_name',
        'driver_type',
        'service_area_id',
        'avatar_path',
        'vehicle_class',
        'kyc_status',
        'kyc_reject_reason',
        'national_id',
        'license_number',
        'license_expiry',
        'commission_override_type',
        'commission_override_value',
        'earning_calc_mode',
        'presence',
        'last_lat',
        'last_lng',
        'last_location_at',
        'rating_avg',
        'trips_count',
        'cancelled_orders_count',
        'rejected_orders_count',
        'approved_at',
        'suspended_at',
    ];

    protected $hidden = [
        'national_id',
        'license_number',
    ];

    protected function casts(): array
    {
        return [
            'rating_avg' => 'decimal:2',
            'commission_override_value' => 'decimal:2',
            'license_expiry' => 'date',
            'last_lat' => 'float',
            'last_lng' => 'float',
            'last_location_at' => 'datetime',
            'approved_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function isCompanyDriver(): bool
    {
        return ($this->driver_type ?: self::TYPE_INDEPENDENT) === self::TYPE_COMPANY;
    }

    public function isIndependentDriver(): bool
    {
        return ! $this->isCompanyDriver();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'captain_user_id', 'user_id');
    }

    public function currentVehicle(): HasOne
    {
        return $this->hasOne(Vehicle::class, 'captain_user_id', 'user_id')->where('is_current', true);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(KycDocument::class, 'captain_user_id', 'user_id');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class, 'captain_user_id', 'user_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'captain_user_id', 'user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class, 'captain_user_id', 'user_id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(EarningEntry::class, 'captain_user_id', 'user_id');
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class, 'captain_user_id', 'user_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(DriverContract::class, 'captain_user_id', 'user_id')->latest('id');
    }

    public function compensationPlans(): HasMany
    {
        return $this->hasMany(DriverCompensationPlan::class, 'captain_user_id', 'user_id')->latest('id');
    }

    public function activeCompensationPlan(): HasOne
    {
        return $this->hasOne(DriverCompensationPlan::class, 'captain_user_id', 'user_id')
            ->where('status', 'approved')
            ->latest('effective_from');
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(DriverShift::class, 'captain_user_id', 'user_id')->latest('shift_date');
    }

    public function violations(): HasMany
    {
        return $this->hasMany(DriverViolation::class, 'captain_user_id', 'user_id')->latest('id');
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(DriverReward::class, 'captain_user_id', 'user_id')->latest('id');
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(DriverDeduction::class, 'captain_user_id', 'user_id')->latest('id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(DriverSettlement::class, 'captain_user_id', 'user_id')->latest('id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(DriverPayout::class, 'captain_user_id', 'user_id')->latest('id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(DriverSubscription::class, 'captain_user_id', 'user_id')->latest('id');
    }

    public function internalNotes(): HasMany
    {
        return $this->hasMany(InternalNote::class, 'notable_id', 'user_id')
            ->where('notable_type', 'captain')
            ->latest('id');
    }

    public function isApproved(): bool
    {
        return $this->kyc_status === 'approved';
    }
}
