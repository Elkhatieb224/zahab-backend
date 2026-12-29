<?php

namespace App\Services\Sms;

use RuntimeException;

class SmsException extends RuntimeException
{
    /**
     * @param  bool  $maybeSent  the provider did not answer in time, so the message may still arrive
     */
    public function __construct(string $message, public readonly bool $maybeSent = false)
    {
        parent::__construct($message);
    }
}
