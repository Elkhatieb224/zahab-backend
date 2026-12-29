<?php

namespace App\Services\Otp;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** An expected refusal. The message is shown to the user as it is. */
class OtpException extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 422,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        $error = ['code' => $this->errorCode, 'message' => $this->getMessage()];
        if ($this->retryAfter === null) {
            return response()->json(['error' => $error], $this->httpStatus);
        }

        return response()->json(
            ['error' => [...$error, 'retry_after' => $this->retryAfter]],
            $this->httpStatus,
            ['Retry-After' => $this->retryAfter],
        );
    }
}
