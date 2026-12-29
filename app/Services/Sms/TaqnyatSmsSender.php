<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Taqnyat Messages API: https://dev.taqnyat.sa/en/doc/sms/
 *
 * Logs never hold the message, the number or the token.
 */
class TaqnyatSmsSender implements SmsSender
{
    public function isEnabled(): bool
    {
        return (bool) config('services.taqnyat.enabled');
    }

    public function send(string $phone, #[\SensitiveParameter] string $body): void
    {
        $token = (string) config('services.taqnyat.token');
        $sender = (string) config('services.taqnyat.sender');
        if ($token === '' || $sender === '') {
            Log::error('Taqnyat is enabled without a token or a sender name');

            throw new SmsException('Taqnyat is not configured');
        }

        // International format without + or 00.
        $recipient = ltrim($phone, '+');
        $timeout = max(1, (int) config('services.taqnyat.timeout'));

        try {
            // Not retried: a second call could send, and charge for, a second message.
            $response = Http::baseUrl((string) config('services.taqnyat.base_url'))
                ->withToken($token)
                ->acceptJson()
                ->connectTimeout(min(5, $timeout))
                ->timeout($timeout)
                ->post('/v1/messages', [
                    'recipients' => [$recipient],
                    'body' => $body,
                    'sender' => $sender,
                ]);
        } catch (ConnectionException $e) {
            $timedOut = str_contains($e->getMessage(), 'cURL error 28');
            Log::warning('Taqnyat could not be reached', ['timed_out' => $timedOut]);

            throw new SmsException('Taqnyat could not be reached', maybeSent: $timedOut);
        }

        if ($this->accepted($response, $recipient)) {
            return;
        }

        $reason = $response->json('message');
        Log::warning('Taqnyat rejected a message', [
            'http_status' => $response->status(),
            'error_code' => $response->json('errorCode') ?? $response->json('code'),
            'reason' => is_string($reason) ? Str::limit($reason, 200) : null,
        ]);

        throw new SmsException('Taqnyat rejected the message');
    }

    private function accepted(Response $response, string $recipient): bool
    {
        // `rejected` is documented as a string such as "[966500000000,]".
        $rejected = (string) json_encode($response->json('rejected'));

        return $response->successful()
            && (int) ($response->json('statusCode') ?? $response->status()) === 201
            && ! str_contains($rejected, $recipient);
    }
}
