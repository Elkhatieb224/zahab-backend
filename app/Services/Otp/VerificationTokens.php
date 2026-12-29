<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Cache;

/**
 * Proof that a number was verified, for the step after the code.
 * One token per number, actor and purpose. It works once and only its hash is kept.
 */
class VerificationTokens
{
    public function issue(string $phone, string $actorType, string $purpose): string
    {
        $token = bin2hex(random_bytes(24));
        Cache::put(
            $this->key($phone, $actorType, $purpose),
            hash('sha256', $token),
            now()->addMinutes((int) config('zahab.otp.token_ttl_minutes')),
        );

        return $token;
    }

    public function consume(
        #[\SensitiveParameter] string $token,
        string $phone,
        string $actorType,
        string $purpose,
    ): bool {
        $key = $this->key($phone, $actorType, $purpose);

        // Locked, so two requests cannot both use the token.
        return (bool) Cache::lock($key.':lock', 10)->get(function () use ($key, $token) {
            $hash = Cache::get($key);

            return is_string($hash)
                && hash_equals($hash, hash('sha256', $token))
                && Cache::forget($key);
        });
    }

    private function key(string $phone, string $actorType, string $purpose): string
    {
        return "mobile_verify:{$purpose}:{$actorType}:{$phone}";
    }
}
