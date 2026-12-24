<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WalletAccount;
use App\Support\SaudiPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MobileAuthController extends Controller
{
    use ApiResponses;

    public function requestOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'actor_type' => ['required', 'in:customer,captain'],
            'purpose' => ['required', 'in:register,login,reset_password'],
        ]);
        $data['phone'] = SaudiPhone::normalize($data['phone']);

        $length = (int) config('zahab.otp_length', 4);
        $min = 10 ** ($length - 1);
        $max = (10 ** $length) - 1;
        $code = app()->environment('production')
            ? (string) random_int($min, $max)
            : str_pad('1234', $length, '0', STR_PAD_LEFT);

        OtpChallenge::query()->create([
            'phone' => $data['phone'],
            'actor_type' => $data['actor_type'],
            'purpose' => $data['purpose'],
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addSeconds((int) config('zahab.otp_ttl', 300)),
            'attempts' => 0,
        ]);

        $payload = [
            'sent' => true,
            'ttl_seconds' => (int) config('zahab.otp_ttl', 300),
            'otp_length' => $length,
        ];

        if (! app()->environment('production')) {
            $payload['debug_code'] = $code;
        }

        return $this->ok($payload);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'actor_type' => ['required', 'in:customer,captain'],
            'purpose' => ['required', 'in:register,login,reset_password'],
            'code' => ['required', 'string'],
        ]);
        $data['phone'] = SaudiPhone::normalize($data['phone']);

        $result = $this->consumeOtp($data['phone'], $data['actor_type'], $data['purpose'], $data['code']);
        if ($result instanceof JsonResponse) {
            return $result;
        }

        $user = User::query()
            ->where('actor_type', $data['actor_type'])
            ->where('phone', $data['phone'])
            ->first();

        if ($data['purpose'] === 'register' && ! $user) {
            return $this->ok([
                'next' => 'complete_profile',
                'verified' => true,
                'verification_token' => $this->issueVerificationToken($data['phone'], $data['actor_type'], 'register'),
            ]);
        }

        if (! $user) {
            return $this->error('user_not_found', 'User not found', 404);
        }

        if (! $user->isActive()) {
            return $this->error('account_inactive', 'Account inactive', 403);
        }

        return $this->ok($this->sessionPayload($user));
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'actor_type' => ['required', 'in:customer,captain'],
            'password' => ['required', 'string'],
        ]);
        $data['phone'] = SaudiPhone::normalize($data['phone']);

        $user = User::query()
            ->where('actor_type', $data['actor_type'])
            ->where('phone', $data['phone'])
            ->first();

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            return $this->error('invalid_credentials', 'Invalid credentials', 401);
        }

        if (! $user->isActive()) {
            return $this->error('account_inactive', 'Account inactive', 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return $this->ok($this->sessionPayload($user));
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'actor_type' => ['required', 'in:customer,captain'],
            'full_name' => ['required', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'min:8'],
            'email' => ['nullable', 'email'],
            'vehicle_class' => ['required_if:actor_type,captain', 'in:bike,car'],
            'national_id' => ['nullable', 'string', 'max:32'],
            'plate' => ['nullable', 'string', 'max:32'],
            'iban' => ['nullable', 'string', 'max:34'],
            'vehicle_details' => ['nullable', 'string', 'max:255'],
            'verification_token' => ['nullable', 'string'],
            'otp_code' => ['nullable', 'string'],
        ]);
        $data['phone'] = SaudiPhone::normalize($data['phone']);

        $verified = $this->assertPhoneVerified($data);
        if ($verified instanceof JsonResponse) {
            return $verified;
        }

        $exists = User::query()
            ->where('actor_type', $data['actor_type'])
            ->where('phone', $data['phone'])
            ->exists();

        if ($exists) {
            return $this->error('phone_taken', 'Phone already registered for this actor', 422);
        }

        $user = DB::transaction(function () use ($data) {
            $user = User::query()->create([
                'actor_type' => $data['actor_type'],
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'] ?? null,
                'status' => 'active',
            ]);

            if ($data['actor_type'] === 'customer') {
                Customer::query()->create([
                    'user_id' => $user->id,
                    'full_name' => $data['full_name'],
                    'avatar_initials' => mb_substr($data['full_name'], 0, 2),
                ]);
                WalletAccount::query()->create([
                    'customer_user_id' => $user->id,
                    'balance_sar' => 0,
                ]);
            } else {
                Captain::query()->create([
                    'user_id' => $user->id,
                    'full_name' => $data['full_name'],
                    'vehicle_class' => $data['vehicle_class'],
                    'national_id' => $data['national_id'] ?? null,
                    'kyc_status' => 'draft',
                    'presence' => 'offline',
                ]);
            }

            return $user;
        });

        return $this->ok($this->sessionPayload($user->fresh(['customer', 'captain'])), 201);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => ['required', 'string'],
            'actor_type' => ['required', 'in:customer,captain'],
        ]);

        $request->merge(['purpose' => 'reset_password']);

        return $this->requestOtp($request);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'actor_type' => ['required', 'in:customer,captain'],
            'code' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ]);
        $data['phone'] = SaudiPhone::normalize($data['phone']);

        $result = $this->consumeOtp($data['phone'], $data['actor_type'], 'reset_password', $data['code']);
        if ($result instanceof JsonResponse) {
            return $result;
        }

        $user = User::query()
            ->where('actor_type', $data['actor_type'])
            ->where('phone', $data['phone'])
            ->first();

        if (! $user) {
            return $this->error('user_not_found', 'User not found', 404);
        }

        $user->forceFill([
            'password' => $data['password'],
            'token_version' => ((int) $user->token_version) + 1,
        ])->save();
        $user->tokens()->delete();

        return $this->ok(['reset' => true]);
    }

    public function refresh(Request $request): JsonResponse
    {
        return $this->error('not_implemented', 'Use Sanctum token until refresh tokens land', 501);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return $this->ok(['logged_out' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load(['customer', 'captain']);

        return $this->ok($this->userPayload($user));
    }

    public function updateMe(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'full_name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email'],
        ]);

        if (array_key_exists('email', $data)) {
            $user->email = $data['email'];
            $user->save();
        }

        if (isset($data['full_name'])) {
            if ($user->actor_type === 'customer' && $user->customer) {
                $user->customer->update(['full_name' => $data['full_name']]);
            }
            if ($user->actor_type === 'captain' && $user->captain) {
                $user->captain->update(['full_name' => $data['full_name']]);
            }
        }

        return $this->ok($this->userPayload($user->fresh(['customer', 'captain'])));
    }

    public function changePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if (! $user->password || ! Hash::check($data['current_password'], $user->password)) {
            return $this->error('invalid_credentials', 'Current password is incorrect', 422);
        }

        $user->forceFill([
            'password' => $data['password'],
            'token_version' => ((int) $user->token_version) + 1,
        ])->save();
        $user->tokens()->delete();

        return $this->ok($this->sessionPayload($user->fresh(['customer', 'captain'])));
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'password' => ['nullable', 'string'],
        ]);

        if ($user->password) {
            if (empty($data['password']) || ! Hash::check($data['password'], $user->password)) {
                return $this->error('invalid_credentials', 'Password required to delete account', 422);
            }
        }

        $user->forceFill([
            'status' => 'deleted',
            'status_reason' => 'user_requested',
            'token_version' => ((int) $user->token_version) + 1,
        ])->save();
        $user->tokens()->delete();
        $user->delete();

        return $this->ok(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionPayload(User $user): array
    {
        $user->loadMissing(['customer', 'captain']);

        return [
            'access_token' => $this->issueToken($user),
            'token_type' => 'Bearer',
            'expires_in_days' => (int) config('zahab.mobile_token_days', 30),
            'next' => $this->nextFor($user),
            'user' => $this->userPayload($user),
        ];
    }

    private function issueToken(User $user): string
    {
        $days = max(1, (int) config('zahab.mobile_token_days', 30));

        return $user->createToken(
            'mobile:v'.(int) $user->token_version,
            ['*'],
            now()->addDays($days),
        )->plainTextToken;
    }

    private function consumeOtp(string $phone, string $actorType, string $purpose, string $code): true|JsonResponse
    {
        $challenge = OtpChallenge::query()
            ->where('phone', $phone)
            ->where('actor_type', $actorType)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $challenge || $challenge->expires_at->isPast()) {
            return $this->error('otp_invalid', 'OTP expired or missing', 422);
        }

        if ($challenge->attempts >= 5) {
            return $this->error('otp_locked', 'Too many attempts', 429);
        }

        if (! Hash::check($code, $challenge->code_hash)) {
            $challenge->increment('attempts');

            return $this->error('otp_invalid', 'Invalid OTP', 422);
        }

        $challenge->forceFill(['consumed_at' => now()])->save();

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPhoneVerified(array $data): true|JsonResponse
    {
        if (! empty($data['verification_token'])) {
            $ok = $this->consumeVerificationToken(
                (string) $data['verification_token'],
                $data['phone'],
                $data['actor_type'],
                'register',
            );
            if (! $ok) {
                return $this->error('otp_invalid', 'Phone verification required', 422);
            }

            return true;
        }

        if (! empty($data['otp_code'])) {
            $result = $this->consumeOtp($data['phone'], $data['actor_type'], 'register', (string) $data['otp_code']);
            if ($result instanceof JsonResponse) {
                return $result;
            }

            return true;
        }

        return $this->error('otp_required', 'Phone verification required before registration', 422);
    }

    private function issueVerificationToken(string $phone, string $actorType, string $purpose): string
    {
        $token = bin2hex(random_bytes(24));
        cache()->put($this->verificationCacheKey($token), [
            'phone' => $phone,
            'actor_type' => $actorType,
            'purpose' => $purpose,
        ], now()->addMinutes(15));

        return $token;
    }

    private function consumeVerificationToken(string $token, string $phone, string $actorType, string $purpose): bool
    {
        $payload = cache()->get($this->verificationCacheKey($token));
        if (! is_array($payload)) {
            return false;
        }

        $ok = ($payload['phone'] ?? null) === $phone
            && ($payload['actor_type'] ?? null) === $actorType
            && ($payload['purpose'] ?? null) === $purpose;

        if ($ok) {
            cache()->forget($this->verificationCacheKey($token));
        }

        return $ok;
    }

    private function verificationCacheKey(string $token): string
    {
        return 'mobile_verify:'.$token;
    }

    private function nextFor(User $user): string
    {
        if ($user->actor_type === 'captain') {
            $status = $user->captain?->kyc_status;
            if ($status !== 'approved') {
                return 'kyc';
            }
        }

        return 'home';
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        $captain = $user->captain;

        return [
            'public_id' => $user->public_id,
            'actor_type' => $user->actor_type,
            'phone' => $user->phone,
            'email' => $user->email,
            'status' => $user->status,
            'customer' => $user->customer,
            'captain' => $captain ? [
                'full_name' => $captain->full_name,
                'vehicle_class' => $captain->vehicle_class,
                'kyc_status' => $captain->kyc_status,
                'kyc_reject_reason' => $captain->kyc_reject_reason,
                'presence' => $captain->presence,
                'rating_avg' => $captain->rating_avg,
                'trips_count' => $captain->trips_count,
                'national_id_last4' => $captain->national_id ? substr($captain->national_id, -4) : null,
            ] : null,
        ];
    }
}
