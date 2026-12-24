<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'key',
        'group',
        'label_ar',
        'label_en',
        'value_json',
        'is_secret',
        'encrypted_value',
        'updated_by',
        'updated_at',
    ];

    protected $hidden = [
        'encrypted_value',
    ];

    protected function casts(): array
    {
        return [
            'value_json' => 'array',
            'is_secret' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    /**
     * Read a platform setting from the existing settings table.
     * Values may be stored as a scalar, or as ['value' => ...].
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $row = static::query()->find($key);
        if (! $row) {
            return $default;
        }

        $json = $row->value_json;
        if (is_array($json) && array_key_exists('value', $json)) {
            return $json['value'];
        }

        return $json ?? $default;
    }

    public static function setValue(
        string $key,
        mixed $value,
        string $group = 'general',
        ?string $type = null,
        ?int $adminId = null,
    ): self {
        $payload = is_array($value) ? $value : ['value' => $value];
        if ($type !== null) {
            $payload['type'] = $type;
        }

        return static::query()->updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value_json' => $payload,
                'updated_by' => $adminId,
                'updated_at' => now(),
            ]
        );
    }

    public function setSecretValue(?string $plain): void
    {
        $this->is_secret = true;
        $this->value_json = ['configured' => $plain !== null && $plain !== ''];
        $this->encrypted_value = ($plain !== null && $plain !== '')
            ? Crypt::encryptString($plain)
            : null;
    }

    public function hasSecretValue(): bool
    {
        return $this->is_secret && ! empty($this->encrypted_value);
    }

    public function getSecretValue(): ?string
    {
        if (! $this->is_secret || empty($this->encrypted_value)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->encrypted_value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function maskedDisplay(): string
    {
        if ($this->is_secret) {
            return ! empty($this->encrypted_value) ? '••••••••••••' : '—';
        }

        if (is_array($this->value_json)) {
            if (array_key_exists('value', $this->value_json)) {
                return (string) $this->value_json['value'];
            }

            return json_encode($this->value_json, JSON_UNESCAPED_UNICODE) ?: '';
        }

        return '';
    }
}
