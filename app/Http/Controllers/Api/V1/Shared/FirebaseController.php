<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Services\Firebase\FirebaseCredentials;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FirebaseController extends Controller
{
    use ApiResponses;

    /**
     * Custom token the app exchanges for a Firebase session, used to read live orders.
     */
    public function token(Request $request, FirebaseCredentials $credentials): JsonResponse
    {
        if (! $credentials->isConfigured()) {
            return $this->error('realtime_unavailable', 'Realtime is not configured', 503);
        }

        return $this->ok(['token' => $credentials->customTokenFor($request->user())]);
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
            'platform' => ['required', 'in:android,ios'],
        ]);

        // A device belongs to whoever signed in last.
        DeviceToken::query()->updateOrCreate(
            ['token_hash' => DeviceToken::hashFor($data['token'])],
            [
                'user_id' => $request->user()->id,
                'token' => $data['token'],
                'platform' => $data['platform'],
                'last_seen_at' => now(),
            ],
        );

        return $this->ok(['registered' => true]);
    }

    public function unregisterDevice(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:4096']]);

        DeviceToken::query()
            ->where('user_id', $request->user()->id)
            ->where('token_hash', DeviceToken::hashFor($data['token']))
            ->delete();

        return $this->ok(['unregistered' => true]);
    }
}
