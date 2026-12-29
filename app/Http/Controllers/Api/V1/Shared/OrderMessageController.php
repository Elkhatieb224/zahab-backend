<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderMessageController extends Controller
{
    use ApiResponses;

    public function index(Request $request, Order $order): JsonResponse
    {
        if (! $this->canAccess($request, $order)) {
            return $this->error('forbidden', 'Not allowed', 403);
        }

        $messages = OrderMessage::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->map(fn (OrderMessage $message) => $this->present($message));

        return $this->ok($messages);
    }

    public function store(Request $request, Order $order): JsonResponse
    {
        if (! $this->canAccess($request, $order)) {
            return $this->error('forbidden', 'Not allowed', 403);
        }

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'image_source' => [
                'nullable',
                'required_with:image',
                Rule::in(['gallery', 'camera', 'in_app_screenshot']),
            ],
            'audio' => [
                'nullable',
                'file',
                'max:10240',
                'mimetypes:audio/mp4,audio/aac,audio/x-m4a,audio/m4a,audio/mpeg,audio/wav,audio/x-wav,audio/webm,audio/ogg,video/mp4,application/octet-stream',
            ],
            'audio_duration_ms' => ['nullable', 'integer', 'min:1', 'max:300000'],
        ]);

        $body = trim((string) ($data['body'] ?? ''));
        $hasImage = $request->hasFile('image');
        $hasAudio = $request->hasFile('audio');
        if ($hasImage && $hasAudio) {
            return $this->error('validation_error', 'أرسل صورة أو رسالة صوتية في كل مرة', 422);
        }
        if ($body === '' && ! $hasImage && ! $hasAudio) {
            return $this->error('validation_error', 'اكتب رسالة أو أرفق صورة أو تسجيلاً صوتياً', 422);
        }

        $path = null;
        $source = null;
        if ($hasImage) {
            $source = $data['image_source'];
            $path = $request->file('image')->store('chat/'.$order->id, 'local');
        }

        $audioPath = null;
        $duration = null;
        if ($hasAudio) {
            $audioPath = $request->file('audio')->store('chat/'.$order->id, 'local');
            $duration = isset($data['audio_duration_ms']) ? (int) $data['audio_duration_ms'] : null;
        }

        $user = $request->user();
        $message = OrderMessage::query()->create([
            'order_id' => $order->id,
            'sender_actor' => $user->actor_type,
            'sender_id' => $user->id,
            'body' => $body,
            'image_path' => $path,
            'image_source' => $source,
            'audio_path' => $audioPath,
            'audio_duration_ms' => $duration,
            'created_at' => now(),
        ]);

        return $this->ok($this->present($message), 201);
    }

    public function image(Request $request, Order $order, OrderMessage $message): StreamedResponse|JsonResponse
    {
        if (! $this->canAccess($request, $order)) {
            return $this->error('forbidden', 'Not allowed', 403);
        }
        if ((int) $message->order_id !== (int) $order->id || ! $message->image_path) {
            return $this->error('not_found', 'الصورة غير موجودة', 404);
        }
        if (! Storage::disk('local')->exists($message->image_path)) {
            return $this->error('not_found', 'الصورة غير موجودة', 404);
        }

        return Storage::disk('local')->response($message->image_path);
    }

    public function audio(Request $request, Order $order, OrderMessage $message): StreamedResponse|JsonResponse
    {
        if (! $this->canAccess($request, $order)) {
            return $this->error('forbidden', 'Not allowed', 403);
        }
        if ((int) $message->order_id !== (int) $order->id || ! $message->audio_path) {
            return $this->error('not_found', 'التسجيل غير موجود', 404);
        }
        if (! Storage::disk('local')->exists($message->audio_path)) {
            return $this->error('not_found', 'التسجيل غير موجود', 404);
        }

        return Storage::disk('local')->response($message->audio_path);
    }

    /** @return array<string, mixed> */
    private function present(OrderMessage $message): array
    {
        return [
            'id' => $message->id,
            'sender_actor' => $message->sender_actor,
            'body' => $message->body,
            'created_at' => optional($message->created_at)?->toIso8601String(),
            'has_image' => filled($message->image_path),
            'image_source' => $message->image_source,
            'captured_in_app' => $message->capturedInApp(),
            'has_audio' => filled($message->audio_path),
            'audio_duration_ms' => $message->audio_duration_ms,
        ];
    }

    private function canAccess(Request $request, Order $order): bool
    {
        $user = $request->user();
        $order->loadMissing('assignment');
        if ($user->actor_type === 'customer') {
            return (int) $order->customer_user_id === (int) $user->id;
        }
        if ($user->actor_type === 'captain') {
            return $order->isHeldBy((int) $user->id);
        }

        return false;
    }
}
