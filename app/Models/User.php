<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $authPasswordName = 'password_hash';

    protected $fillable = [
        'public_id',
        'actor_type',
        'phone',
        'email',
        'password',
        'password_hash',
        'status',
        'status_reason',
        'suspended_at',
        'token_version',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'password_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'last_login_at' => 'datetime',
            'suspended_at' => 'datetime',
            'token_version' => 'integer',
        ];
    }

    /**
     * Request/API field `password` stored in `password_hash`.
     */
    protected function password(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->attributes['password_hash'] ?? null,
            set: function ($value) {
                if ($value !== null && ! Hash::isHashed($value)) {
                    $value = Hash::make($value);
                }

                return ['password_hash' => $value];
            },
        );
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (empty($user->public_id)) {
                $user->public_id = (string) Str::ulid();
            }
        });
    }

    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class, 'user_id');
    }

    public function captain(): HasOne
    {
        return $this->hasOne(Captain::class, 'user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'opener_user_id');
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class, 'complainant_user_id');
    }

    public function policyAcceptances(): HasMany
    {
        return $this->hasMany(PolicyAcceptance::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
