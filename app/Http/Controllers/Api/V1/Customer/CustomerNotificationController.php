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
            $rows->through(fn (AppNotification $n) => [
                'id' => $n->id,
                'title' => $n->title,
                'body' => $n->body,
                'is_read' => $n->is_read,
                'category' => $n->category,
                'created_at' => optional($n->created_at)?->toIso8601String(),
            ])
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
}
