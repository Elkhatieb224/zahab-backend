<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function log(
        string $action,
        string $entityType,
        string $entityId,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        ?int $actorAdminId = null,
        string $result = 'ok',
    ): void {
        $before = $this->redact($before);
        $after = $this->redact($after);

        if (! class_exists(AuditLog::class)) {
            return;
        }

        AuditLog::query()->create([
            'actor_admin_id' => $actorAdminId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_json' => $before,
            'after_json' => $after,
            'reason' => $reason,
            'result' => $result,
            'ip' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $data
     * @return array<string, mixed>|null
     */
    private function redact(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        $blockedPatterns = [
            'password',
            'secret',
            'token',
            'encrypted_value',
            'api_key',
            'server_key',
            'private_key',
            'card_number',
            'cvv',
            'pan',
        ];

        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            $isBlocked = false;
            foreach ($blockedPatterns as $pattern) {
                if (str_contains($lower, $pattern)) {
                    $isBlocked = true;
                    break;
                }
            }

            if ($isBlocked) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }
}
