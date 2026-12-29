<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits sends per number, purpose and IP, and wrong tries per number.
 * A scope is one number, actor and purpose.
 */
class OtpRateLimiter
{
    /**
     * Counts one send or refuses it. Call it while holding the lock of the number.
     *
     * @throws OtpException
     */
    public function reserveSend(string $phone, string $scope, ?string $ip): void
    {
        if (RateLimiter::tooManyAttempts($this->cooldownKey($scope), 1)) {
            throw $this->cooldown(RateLimiter::availableIn($this->cooldownKey($scope)));
        }

        if (RateLimiter::tooManyAttempts($this->phoneKey($phone), $this->limit('max_sends_per_phone'))) {
            throw $this->sendLimit($this->phoneKey($phone));
        }

        // Counted first, as requests for other numbers run at the same time.
        $ipKey = 'otp-send-ip:'.$ip;
        if (RateLimiter::hit($ipKey, $this->window()) > $this->limit('max_sends_per_ip')) {
            throw $this->sendLimit($ipKey);
        }

        RateLimiter::hit($this->phoneKey($phone), $this->window());
        RateLimiter::hit($this->cooldownKey($scope), $this->limit('resend_seconds'));
    }

    /** Gives the send back when nothing was sent. The IP count stays. */
    public function releaseSend(string $phone, string $scope): void
    {
        RateLimiter::decrement($this->phoneKey($phone), $this->window());
        RateLimiter::clear($this->cooldownKey($scope));
    }

    /** @throws OtpException */
    public function ensureMayVerify(string $scope): void
    {
        $key = $this->failureKey($scope);
        if (RateLimiter::tooManyAttempts($key, $this->limit('max_failures_per_phone'))) {
            throw new OtpException(
                'otp_locked',
                'محاولات كثيرة غير صحيحة. حاول مرة أخرى لاحقًا.',
                429,
                RateLimiter::availableIn($key),
            );
        }
    }

    public function recordFailure(string $scope): void
    {
        RateLimiter::hit($this->failureKey($scope), $this->window());
    }

    public function clearFailures(string $scope): void
    {
        RateLimiter::clear($this->failureKey($scope));
    }

    public function cooldown(int $seconds): OtpException
    {
        $seconds = max(1, $seconds);

        return new OtpException(
            'otp_cooldown',
            "أرسلنا لك رمزًا قبل قليل. تقدر تطلب رمزًا جديدًا بعد {$seconds} ثانية.",
            429,
            $seconds,
        );
    }

    private function sendLimit(string $key): OtpException
    {
        return new OtpException(
            'otp_send_limit',
            'طلبت رموزًا كثيرة. حاول مرة أخرى لاحقًا.',
            429,
            RateLimiter::availableIn($key),
        );
    }

    private function limit(string $name): int
    {
        return max(1, (int) config("zahab.otp.{$name}"));
    }

    private function window(): int
    {
        return $this->limit('window_seconds');
    }

    private function phoneKey(string $phone): string
    {
        return 'otp-send-phone:'.$phone;
    }

    private function cooldownKey(string $scope): string
    {
        return 'otp-cooldown:'.$scope;
    }

    private function failureKey(string $scope): string
    {
        return 'otp-failures:'.$scope;
    }
}
