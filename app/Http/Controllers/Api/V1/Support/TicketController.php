<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Services\Support\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    use ApiResponses;

    public function store(Request $request, SupportService $support): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:5000'],
            'order_id' => ['nullable', 'integer'],
        ]);

        try {
            $ticket = $support->open(
                $request->user(),
                $data['subject'],
                $data['body'],
                isset($data['order_id']) ? (int) $data['order_id'] : null,
            );
        } catch (\Throwable $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok([
            'id' => $ticket->id,
            'public_id' => $ticket->public_id,
            'status' => $ticket->status,
            'subject' => $ticket->subject,
        ], 201);
    }
}
