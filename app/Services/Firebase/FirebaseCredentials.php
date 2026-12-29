<?php

namespace App\Services\Firebase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Service account access: OAuth tokens for server calls, custom tokens for app sign-in.
 */
class FirebaseCredentials
{
    private const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    private const CUSTOM_TOKEN_AUDIENCE = 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit';

    private const SCOPES = [
        'https://www.googleapis.com/auth/firebase.messaging',
        'https://www.googleapis.com/auth/firebase.database',
        'https://www.googleapis.com/auth/userinfo.email',
    ];

    public function isConfigured(): bool
    {
        return $this->account() !== null;
    }

    public function projectId(): string
    {
        return (string) config('firebase.project_id');
    }

    public function databaseUrl(): string
    {
        return rtrim((string) config('firebase.database_url'), '/');
    }

    public function accessToken(): string
    {
        $account = $this->requireAccount();
        $cacheKey = 'firebase:access_token:'.sha1($account['client_email'].$account['private_key']);

        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return Crypt::decryptString($cached);
        }

        $now = time();
        $response = Http::asForm()
            ->timeout((int) config('firebase.timeout_seconds'))
            ->post(self::TOKEN_URI, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->sign([
                    'iss' => $account['client_email'],
                    'scope' => implode(' ', self::SCOPES),
                    'aud' => self::TOKEN_URI,
                    'iat' => $now,
                    'exp' => $now + 3600,
                ], $account['private_key']),
            ])
            ->throw();

        $token = (string) $response->json('access_token');
        if ($token === '') {
            throw new RuntimeException('Firebase access token missing from response');
        }

        $ttl = max(60, (int) $response->json('expires_in', 3600) - 300);
        Cache::put($cacheKey, Crypt::encryptString($token), $ttl);

        return $token;
    }

    public function customTokenFor(User $user): string
    {
        $account = $this->requireAccount();
        $now = time();

        return $this->sign([
            'iss' => $account['client_email'],
            'sub' => $account['client_email'],
            'aud' => self::CUSTOM_TOKEN_AUDIENCE,
            'iat' => $now,
            'exp' => $now + 3600,
            'uid' => $user->public_id,
            'claims' => ['actor_type' => $user->actor_type],
        ], $account['private_key']);
    }

    /**
     * @return array{client_email: string, private_key: string}
     */
    private function requireAccount(): array
    {
        return $this->account() ?? throw new RuntimeException('Firebase is not configured');
    }

    /**
     * @return array{client_email: string, private_key: string}|null
     */
    private function account(): ?array
    {
        $path = (string) config('firebase.credentials');
        if ($path === '' || $this->projectId() === '' || $this->databaseUrl() === '') {
            return null;
        }

        if (! is_file($path)) {
            $path = base_path($path);
            if (! is_file($path)) {
                return null;
            }
        }

        $json = json_decode((string) file_get_contents($path), true);
        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            Log::warning('Firebase service account file is invalid');

            return null;
        }

        if (($json['project_id'] ?? null) !== $this->projectId()) {
            Log::warning('Firebase service account belongs to another project');

            return null;
        }

        return ['client_email' => $json['client_email'], 'private_key' => $json['private_key']];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function sign(array $claims, string $privateKey): string
    {
        $input = $this->encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$this->encode($claims);

        if (! openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign Firebase token');
        }

        return $input.'.'.$this->base64Url($signature);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function encode(array $value): string
    {
        return $this->base64Url(json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
