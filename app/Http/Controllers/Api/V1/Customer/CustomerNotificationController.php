<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerNotificationController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $rows = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->where('channel', '!=', 'push')
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated(
            $rows->through(function (AppNotification $n) {
                $data = is_array($n->data_json) ? $n->data_json : [];

                return [
                    'id' => $n->id,
                    'title' => $n->title,
                    'body' => $n->body,
                    'is_read' => (bool) $n->is_read,
                    'category' => $n->category,
                    'order_id' => isset($data['order_id']) ? (string) $data['order_id'] : null,
                    'offer_id' => isset($data['offer_id']) ? (string) $data['offer_id'] : null,
                    'status' => isset($data['status']) ? (string) $data['status'] : null,
                    'created_at' => optional($n->created_at)?->toIso8601String(),
                ];
            })
        );
    }

    public function markRead(Request $request, int $notification, NotificationService $notifications): JsonResponse
    {
        $owned = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->where('id', $notification)
            ->exists();
        if (! $owned) {
            return $this->error('not_found', 'Notification not found', 404);
        }

        $notifications->markRead($request->user(), $notification);

        return $this->ok(['read' => true]);
    }

    public function markAllRead(Request $request, NotificationService $notifications): JsonResponse
    {
        $notifications->markAllRead($request->user());

        return $this->ok(['read' => true]);
    }
}
