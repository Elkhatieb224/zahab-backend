<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $fillable = [
        'public_id',
        'customer_user_id',
        'service_type',
        'service_area_id',
        'status',
        'title',
        'price_sar',
        'purchases_amount_sar',
        'delivery_fee_sar',
        'extra_places_fee_sar',
        'discount_sar',
        'tax_sar',
        'platform_commission_sar',
        'total_paid_sar',
        'payment_status',
        'payment_method',
        'is_disputed',
        'reconciliation_status',
        'reconciliation_diff_sar',
        'offers_count',
        'payload',
        'pickup_address',
        'pickup_lat',
        'pickup_lng',
        'delivery_address',
        'delivery_lat',
        'delivery_lng',
        'pricing_snapshot_json',
        'coupon_code',
        'cancel_reason',
        'cancel_note',
        'cancelled_by_actor',
        'cancelled_by_user_id',
        'status_changed_at',
        'accepted_at',
        'picked_up_at',
        'on_the_way_at',
        'completed_at',
        'cancelled_at',
        'delivery_code_hash',
        'delivery_code_cipher',
        'delivery_code_expires_at',
        'delivery_code_attempts',
        'delivery_code_used_at',
        'delivery_code_verified_at',
        'delivery_verification_result',
    ];

    protected $hidden = [
        'delivery_code_hash',
        'delivery_code_cipher',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'pricing_snapshot_json' => 'array',
            'price_sar' => 'decimal:2',
            'purchases_amount_sar' => 'decimal:2',
            'delivery_fee_sar' => 'decimal:2',
            'extra_places_fee_sar' => 'decimal:2',
            'discount_sar' => 'decimal:2',
            'tax_sar' => 'decimal:2',
            'platform_commission_sar' => 'decimal:2',
            'total_paid_sar' => 'decimal:2',
            'reconciliation_diff_sar' => 'decimal:2',
            'pickup_lat' => 'decimal:7',
            'pickup_lng' => 'decimal:7',
            'delivery_lat' => 'decimal:7',
            'delivery_lng' => 'decimal:7',
            'is_disputed' => 'boolean',
            'status_changed_at' => 'datetime',
            'accepted_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'on_the_way_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'delivery_code_expires_at' => 'datetime',
            'delivery_code_used_at' => 'datetime',
            'delivery_code_verified_at' => 'datetime',
            'delivery_code_attempts' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            if (empty($order->public_id)) {
                $order->public_id = (string) Str::ulid();
            }
            if (empty($order->status_changed_at)) {
                $order->status_changed_at = now();
            }
        });
    }

    /**
     * Mobile APIs address orders by public_id. Numeric ids remain accepted
     * so existing admin tools and older tests keep working.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        $query = static::query();

        if (is_numeric($value)) {
            return $query->where(function ($inner) use ($value): void {
                $inner->where('id', (int) $value)->orWhere('public_id', $value);
            })->firstOrFail();
        }

        return $query->where('public_id', $value)->firstOrFail();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(Assignment::class);
    }

    /**
     * The assignment that counts now. A cancelled one only counts while the order itself is closed,
     * so its captain loses access when the order is sent again.
     */
    public function currentAssignment(): ?Assignment
    {
        $assignment = $this->assignment;
        $isClosed = in_array($this->status, ['delivered', 'cancelled'], true);

        return $assignment && ($isClosed || in_array($assignment->status, ['active', 'queued'], true)) ? $assignment : null;
    }

    public function isHeldBy(int $captainUserId): bool
    {
        return (int) $this->currentAssignment()?->captain_user_id === $captainUserId;
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(OrderLocation::class)->orderByDesc('recorded_at');
    }

    /**
     * Position of the captain who holds the order now. Archived rows never match.
     */
    public function latestLocation(): HasOne
    {
        return $this->hasOne(OrderLocation::class)->where('is_current', true);
    }

    public function tripPoints(): HasMany
    {
        return $this->hasMany(OrderTripPoint::class)->orderBy('id');
    }

    public function searchAttempts(): HasMany
    {
        return $this->hasMany(OrderSearchAttempt::class)->orderBy('attempt_no');
    }

    public function latestSearchAttempt(): HasOne
    {
        return $this->hasOne(OrderSearchAttempt::class)->latestOfMany();
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(OrderReceipt::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OrderMessage::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    public function earningEntries(): HasMany
    {
        return $this->hasMany(EarningEntry::class);
    }

    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class)->orderBy('id');
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_user_id', 'user_id');
    }

    public function computeExpectedTotalSar(): string
    {
        $purchases = (float) ($this->purchases_amount_sar ?? 0);
        $delivery = (float) ($this->delivery_fee_sar ?: ($this->price_sar ?? 0));
        $extraPlaces = app(\App\Services\Pricing\ExtraPlaceFee::class)->forOrder($this);
        $operational = app(\App\Services\Pricing\CustomerOfferQuote::class)->operationalFee($this);
        $tax = (float) ($this->tax_sar ?? 0);
        $discount = (float) ($this->discount_sar ?? 0);

        return number_format(max(0, $purchases + $delivery + $extraPlaces + $operational + $tax - $discount), 2, '.', '');
    }
}
