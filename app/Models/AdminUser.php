<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

class AdminUser extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $table = 'admin_users';

    protected $authPasswordName = 'password_hash';

    protected $fillable = [
        'email',
        'password',
        'password_hash',
        'display_name',
        'status',
        'mfa_secret',
        'token_version',
        'failed_login_count',
        'locked_until',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'password_hash',
        'mfa_secret',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'token_version' => 'integer',
            'failed_login_count' => 'integer',
        ];
    }

    /**
     * Request field `password` stored in `password_hash`.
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

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'admin_user_roles');
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(AdminPermissionOverride::class);
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(AdminScope::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_admin_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
