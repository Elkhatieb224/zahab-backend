<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Otp\OtpService;
use App\Services\Otp\VerificationTokens;
use App\Support\SaudiPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MobileAuthController extends Controller
{
    use ApiResponses;

    public function __construct(
        private readonly OtpService $otp,
        private readonly VerificationTokens $verifications,
    ) {}

    public function requestOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'actor_type' => ['required', 'in:customer,captain'],
            'purpose' => ['required', 'in:register,login,reset_password'],
        ]);
        $data['phone'] = SaudiPhone::normalize($data['phone']);

        $hasAccount = User::query()
            ->where('actor_type', $data['actor_type'])
            ->where('phone', $data['phone'])
            ->exists();
        $isRegistering = $data['purpose'] === 'register';

        if ($isRegistering && $hasAccount) {
            return $this->phoneTaken();
        }

        // Without an account nothing is sent, and the answer does not reveal it.
        return $this->ok($this->otp->send(
            $data['phone'],
            $data['actor_type'],
            $data['purpose'],
            $request->ip(),
            deliver: $isRegistering || $hasAccount,
        ));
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

        $this->otp->verify($data['phone'], $data['actor_type'], $data['purpose'], $data['code']);

        $user = User::query()
            ->where('actor_type', $data['actor_type'])
            ->where('phone', $data['phone'])
            ->first();

        if ($data['purpose'] === 'register') {
            return $user ? $this->phoneTaken() : $this->verified($data, 'complete_profile');
        }

        if (! $user) {
            return $this->error('user_not_found', 'User not found', 404);
        }

        if (! $user->isActive()) {
            return $this->error('account_inactive', 'Account inactive', 403);
        }

        // A reset code only allows a new password. It does not sign in.
        if ($data['purpose'] === 'reset_password') {
            return $this->verified($data, 'new_password');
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
            return $this->phoneTaken();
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
            'verification_token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ]);
        $data['phone'] = SaudiPhone::normalize($data['phone']);

        if (! $this->verifications->consume(
            $data['verification_token'],
            $data['phone'],
            $data['actor_type'],
            'reset_password',
        )) {
            return $this->verificationExpired();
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
        $user->deviceTokens()->delete();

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
        // Other devices are signed out; this one registers again with its new session.
        $user->deviceTokens()->delete();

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
        $user->deviceTokens()->delete();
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

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPhoneVerified(array $data): true|JsonResponse
    {
        if (! empty($data['verification_token'])) {
            return $this->verifications->consume(
                (string) $data['verification_token'],
                $data['phone'],
                $data['actor_type'],
                'register',
            ) ? true : $this->verificationExpired();
        }

        if (! empty($data['otp_code'])) {
            $this->otp->verify($data['phone'], $data['actor_type'], 'register', (string) $data['otp_code']);

            return true;
        }

        return $this->error('otp_required', 'Phone verification required before registration', 422);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function verified(array $data, string $next): JsonResponse
    {
        return $this->ok([
            'next' => $next,
            'verified' => true,
            'verification_token' => $this->verifications->issue(
                $data['phone'],
                $data['actor_type'],
                $data['purpose'],
            ),
        ]);
    }

    private function phoneTaken(): JsonResponse
    {
        return $this->error('phone_taken', 'رقم الجوال مسجل من قبل. سجّل الدخول.', 422);
    }

    private function verificationExpired(): JsonResponse
    {
        return $this->error('verification_expired', 'انتهت صلاحية التحقق. اطلب رمزًا جديدًا.', 422);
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
