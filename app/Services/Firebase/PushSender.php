<?php

namespace App\Services\Firebase;

use App\Models\DeviceToken;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class PushSender
{
    public function __construct(private readonly FirebaseCredentials $credentials) {}

    /**
     * Sends through FCM HTTP v1. Unusable device tokens are deleted.
     *
     * @param  array<string, string>  $data
     * @return bool false when FCM rejected the device token
     */
    public function send(DeviceToken $device, string $title, string $body, array $data): bool
    {
        // Sending the same push twice replaces the first one on the device.
        $pushId = $data['push_id'] ?? null;

        $response = Http::withToken($this->credentials->accessToken())
            ->timeout((int) config('firebase.timeout_seconds'))
            ->post("https://fcm.googleapis.com/v1/projects/{$this->credentials->projectId()}/messages:send", [
                'message' => [
                    'token' => $device->token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => (object) $data,
                    'android' => [
                        'priority' => 'high',
                        'notification' => array_filter([
                            'channel_id' => config('firebase.android_channel_id'),
                            'sound' => 'default',
                            'tag' => $pushId,
                        ]),
                    ],
                    'apns' => array_filter([
                        'headers' => array_filter(['apns-collapse-id' => $pushId]),
                        'payload' => ['aps' => ['sound' => 'default']],
                    ]),
                ],
            ]);

        if ($this->rejectsToken($response)) {
            $device->delete();

            return false;
        }

        $response->throw();

        return true;
    }

    private function rejectsToken(Response $response): bool
    {
        $details = collect($response->json('error.details') ?? []);

        return $details->pluck('errorCode')->intersect(['UNREGISTERED', 'SENDER_ID_MISMATCH'])->isNotEmpty()
            || $details->pluck('fieldViolations')->flatten(1)->pluck('field')->contains('message.token');
    }
}
