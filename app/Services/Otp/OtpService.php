<?php

namespace App\Services\Otp;

use App\Models\OtpChallenge;
use App\Services\Sms\SmsException;
use App\Services\Sms\SmsSender;
use App\Support\SaudiPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Creates, sends and checks one-time codes. */
class OtpService
{
    public function __construct(
        private readonly SmsSender $sms,
        private readonly OtpRateLimiter $limiter,
    ) {}

    /**
     * Sends a new code, which replaces the previous one of the same purpose.
     *
     * @param  bool  $deliver  false answers the same way without sending, for numbers without an account
     * @return array<string, mixed>
     *
     * @throws OtpException
     */
    public function send(string $phone, string $actorType, string $purpose, ?string $ip, bool $deliver = true): array
    {
        if (! SaudiPhone::isMobile($phone)) {
            throw new OtpException('invalid_phone', 'أدخل رقم جوال سعودي صحيح.');
        }
        if (! $this->sms->isEnabled() && ! $this->usesTestCode()) {
            throw $this->unavailable();
        }

        // One send at a time per number, so a double tap cannot send twice.
        $lock = Cache::lock('otp-send:'.$phone, (int) config('services.taqnyat.timeout') + 10);
        if (! $lock->get()) {
            throw $this->limiter->cooldown((int) config('zahab.otp.resend_seconds'));
        }

        try {
            $scope = $this->scope($phone, $actorType, $purpose);
            $this->limiter->reserveSend($phone, $scope, $ip);

            if ($deliver) {
                $code = $this->newCode();
                $this->deliver($phone, $scope, $code);
                $this->store($phone, $actorType, $purpose, $code);
            }
        } finally {
            $lock->release();
        }

        return [
            'sent' => true,
            'ttl_seconds' => (int) config('zahab.otp.ttl_seconds'),
            'resend_after_seconds' => (int) config('zahab.otp.resend_seconds'),
            'otp_length' => $this->length(),
            ...(isset($code) && $this->usesTestCode() ? ['debug_code' => $code] : []),
        ];
    }

    /**
     * Uses the code up, or throws.
     *
     * @throws OtpException
     */
    public function verify(
        string $phone,
        string $actorType,
        string $purpose,
        #[\SensitiveParameter] string $code,
    ): void {
        $scope = $this->scope($phone, $actorType, $purpose);
        $this->limiter->ensureMayVerify($scope);

        $challenge = $this->challenges($phone, $actorType, $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();
        if (! $challenge) {
            throw $this->invalid();
        }
        if ($challenge->expires_at->isPast()) {
            throw new OtpException('otp_expired', 'انتهت صلاحية الرمز. اطلب رمزًا جديدًا.');
        }

        // The try is counted before the code is checked, so parallel guesses cannot pass the limit.
        $counted = OtpChallenge::query()
            ->whereKey($challenge->id)
            ->where('attempts', '<', (int) config('zahab.otp.max_attempts'))
            ->increment('attempts');
        if (! $counted) {
            throw new OtpException('otp_locked', 'تجاوزت عدد المحاولات. اطلب رمزًا جديدًا.', 429);
        }

        if (! Hash::check($code, $challenge->code_hash)) {
            $this->limiter->recordFailure($scope);

            throw $this->invalid();
        }

        // Only one of two parallel requests with the right code gets through.
        $used = OtpChallenge::query()
            ->whereKey($challenge->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
        if (! $used) {
            throw $this->invalid();
        }

        $this->limiter->clearFailures($scope);
    }

    private function deliver(string $phone, string $scope, #[\SensitiveParameter] string $code): void
    {
        if (! $this->sms->isEnabled()) {
            return;
        }

        try {
            $this->sms->send($phone, strtr((string) config('zahab.otp.message'), [':code' => $code]));
        } catch (SmsException $e) {
            // The message may still arrive, so its code has to work.
            if ($e->maybeSent) {
                return;
            }

            $this->limiter->releaseSend($phone, $scope);

            throw $this->unavailable();
        }
    }

    private function store(
        string $phone,
        string $actorType,
        string $purpose,
        #[\SensitiveParameter] string $code,
    ): void {
        DB::transaction(function () use ($phone, $actorType, $purpose, $code) {
            $this->challenges($phone, $actorType, $purpose)->delete();
            OtpChallenge::query()->create([
                'phone' => $phone,
                'actor_type' => $actorType,
                'purpose' => $purpose,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addSeconds((int) config('zahab.otp.ttl_seconds')),
                'attempts' => 0,
            ]);
        });
    }

    /** @return Builder<OtpChallenge> */
    private function challenges(string $phone, string $actorType, string $purpose): Builder
    {
        return OtpChallenge::query()
            ->where('phone', $phone)
            ->where('actor_type', $actorType)
            ->where('purpose', $purpose);
    }

    private function newCode(): string
    {
        if ($this->usesTestCode()) {
            return str_pad('1234', $this->length(), '0');
        }

        return str_pad((string) random_int(0, 10 ** $this->length() - 1), $this->length(), '0', STR_PAD_LEFT);
    }

    /** The known code exists only where no SMS is sent and never in production. */
    private function usesTestCode(): bool
    {
        return ! $this->sms->isEnabled() && ! app()->isProduction();
    }

    private function length(): int
    {
        return (int) config('zahab.otp.length');
    }

    private function scope(string $phone, string $actorType, string $purpose): string
    {
        return "{$phone}:{$actorType}:{$purpose}";
    }

    private function invalid(): OtpException
    {
        return new OtpException('otp_invalid', 'رمز التحقق غير صحيح.');
    }

    private function unavailable(): OtpException
    {
        return new OtpException('sms_unavailable', 'تعذر إرسال الرمز الآن. حاول مرة أخرى بعد قليل.', 503);
    }
}
