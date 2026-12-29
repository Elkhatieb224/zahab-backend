<?php

namespace App\Services\Sms;

interface SmsSender
{
    public function isEnabled(): bool;

    /**
     * @param  string  $phone  +9665XXXXXXXX
     *
     * @throws SmsException
     */
    public function send(string $phone, #[\SensitiveParameter] string $body): void;
}
