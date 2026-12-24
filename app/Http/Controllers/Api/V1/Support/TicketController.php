<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Support\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $rows = SupportTicket::query()
            ->where('opener_user_id', $request->user()->id)
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated($rows->through(fn (SupportTicket $t) => $this->present($t)));
    }

    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        if ((int) $ticket->opener_user_id !== (int) $request->user()->id) {
            return $this->error('forbidden', 'Not your ticket', 403);
        }

        $ticket->load('messages');

        return $this->ok([
            ...$this->present($ticket),
            'messages' => $ticket->messages->map(fn (SupportMessage $m) => [
                'author_actor' => $m->author_actor,
                'body' => $m->body,
                'created_at' => optional($m->created_at)?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function store(Request $request, SupportService $support): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:5000'],
            'order_id' => ['nullable'],
        ]);

        try {
            $ticket = $support->open(
                $request->user(),
                $data['subject'],
                $data['body'],
                $data['order_id'] ?? null,
            );
        } catch (\Throwable $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok($this->present($ticket), 201);
    }

    public function reply(Request $request, SupportTicket $ticket): JsonResponse
    {
        if ((int) $ticket->opener_user_id !== (int) $request->user()->id) {
            return $this->error('forbidden', 'Not your ticket', 403);
        }
        if ($ticket->status === 'closed') {
            return $this->error('invalid_state', 'Ticket is closed', 422);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message = SupportMessage::query()->create([
            'ticket_id' => $ticket->id,
            'author_actor' => $request->user()->actor_type,
            'author_id' => $request->user()->id,
            'body' => $data['body'],
            'created_at' => now(),
        ]);

        return $this->ok([
            'author_actor' => $message->author_actor,
            'body' => $message->body,
            'created_at' => optional($message->created_at)?->toIso8601String(),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SupportTicket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'public_id' => $ticket->public_id,
            'status' => $ticket->status,
            'subject' => $ticket->subject,
        ];
    }
}
