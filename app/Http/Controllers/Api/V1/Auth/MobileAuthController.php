<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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

        $code = app()->environment('production')
            ? (string) random_int(100000, 999999)
            : '123456';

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

        $challenge = OtpChallenge::query()
            ->where('phone', $data['phone'])
            ->where('actor_type', $data['actor_type'])
            ->where('purpose', $data['purpose'])
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $challenge || $challenge->expires_at->isPast()) {
            return $this->error('otp_invalid', 'OTP expired or missing', 422);
        }

        if ($challenge->attempts >= 5) {
            return $this->error('otp_locked', 'Too many attempts', 429);
        }

        if (! Hash::check($data['code'], $challenge->code_hash)) {
            $challenge->increment('attempts');

            return $this->error('otp_invalid', 'Invalid OTP', 422);
        }

        $challenge->forceFill(['consumed_at' => now()])->save();

        $user = User::query()
            ->where('actor_type', $data['actor_type'])
            ->where('phone', $data['phone'])
            ->first();

        if ($data['purpose'] === 'register' && ! $user) {
            return $this->ok(['next' => 'complete_profile', 'verified' => true]);
        }

        if (! $user) {
            return $this->error('user_not_found', 'User not found', 404);
        }

        if (! $user->isActive()) {
            return $this->error('account_inactive', 'Account inactive', 403);
        }

        $token = $user->createToken('mobile')->plainTextToken;

        return $this->ok([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'next' => $this->nextFor($user),
            'user' => $this->userPayload($user),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'actor_type' => ['required', 'in:customer,captain'],
            'password' => ['required', 'string'],
        ]);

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
        $token = $user->createToken('mobile')->plainTextToken;

        return $this->ok([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'next' => $this->nextFor($user),
            'user' => $this->userPayload($user),
        ]);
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
        ]);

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
                    'kyc_status' => 'submitted',
                    'presence' => 'offline',
                ]);
            }

            return $user;
        });

        $token = $user->createToken('mobile')->plainTextToken;

        return $this->ok([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'next' => $this->nextFor($user),
            'user' => $this->userPayload($user->fresh(['customer', 'captain'])),
        ], 201);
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

        $verify = $this->verifyOtp(Request::create('/', 'POST', [
            'phone' => $data['phone'],
            'actor_type' => $data['actor_type'],
            'purpose' => 'reset_password',
            'code' => $data['code'],
        ]));

        if ($verify->getStatusCode() >= 400) {
            return $verify;
        }

        $user = User::query()
            ->where('actor_type', $data['actor_type'])
            ->where('phone', $data['phone'])
            ->firstOrFail();

        $user->forceFill([
            'password' => $data['password'],
            'token_version' => $user->token_version + 1,
        ])->save();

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

    private function userPayload(User $user): array
    {
        return [
            'public_id' => $user->public_id,
            'actor_type' => $user->actor_type,
            'phone' => $user->phone,
            'email' => $user->email,
            'status' => $user->status,
            'customer' => $user->customer,
            'captain' => $user->captain,
        ];
    }
}
