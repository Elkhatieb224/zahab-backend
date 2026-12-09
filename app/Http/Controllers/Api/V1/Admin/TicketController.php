<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\Support\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class TicketController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $query = SupportTicket::query()->with('opener')->latest('id');
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));

        return $this->paginated(
            $query->paginate($perPage)->through(fn (SupportTicket $ticket) => [
                'id' => $ticket->id,
                'public_id' => $ticket->public_id,
                'source' => $ticket->source,
                'subject' => $ticket->subject,
                'status' => $ticket->status,
                'opener_user_id' => $ticket->opener_user_id,
                'created_at' => optional($ticket->created_at)?->toIso8601String(),
            ])
        );
    }

    public function reply(Request $request, SupportTicket $ticket, SupportService $support): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        try {
            $message = $support->reply($ticket, (int) auth('admin')->id(), $data['body']);
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok([
            'id' => $message->id,
            'ticket_id' => $ticket->id,
            'body' => $message->body,
            'status' => $ticket->fresh()->status,
        ], 201);
    }
}
