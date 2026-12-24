<?php

namespace App\Services\Support;

use App\Models\Order;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SupportService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function open(User $user, string $subject, string $body, int|string|null $orderId = null): SupportTicket
    {
        if (! in_array($user->actor_type, ['customer', 'captain'], true)) {
            throw new InvalidArgumentException('Only customers and captains can open tickets');
        }

        $resolvedOrderId = null;
        if ($orderId !== null && $orderId !== '') {
            $order = is_numeric($orderId)
                ? Order::query()->where(function ($q) use ($orderId) {
                    $q->where('id', (int) $orderId)->orWhere('public_id', (string) $orderId);
                })->first()
                : Order::query()->where('public_id', (string) $orderId)->first();
            if (! $order) {
                throw new InvalidArgumentException('Order not found');
            }
            $order->loadMissing('assignment');
            if ($user->actor_type === 'customer' && (int) $order->customer_user_id !== (int) $user->id) {
                throw new InvalidArgumentException('Order does not belong to customer');
            }
            if ($user->actor_type === 'captain' && (int) $order->assignment?->captain_user_id !== (int) $user->id) {
                throw new InvalidArgumentException('Order is not assigned to this captain');
            }
            $resolvedOrderId = $order->id;
        }

        return DB::transaction(function () use ($user, $subject, $body, $resolvedOrderId) {
            $orderId = $resolvedOrderId;
            $ticket = SupportTicket::query()->create([
                'source' => $user->actor_type,
                'opener_user_id' => $user->id,
                'order_id' => $orderId,
                'status' => 'open',
                'subject' => $subject,
            ]);

            SupportMessage::query()->create([
                'ticket_id' => $ticket->id,
                'author_actor' => $user->actor_type,
                'author_id' => $user->id,
                'body' => $body,
                'created_at' => now(),
            ]);

            return $ticket->load('messages');
        });
    }

    public function reply(SupportTicket $ticket, int $adminId, string $body): SupportMessage
    {
        if ($ticket->status === 'closed') {
            throw new InvalidArgumentException('Ticket is closed');
        }

        return DB::transaction(function () use ($ticket, $adminId, $body) {
            $message = SupportMessage::query()->create([
                'ticket_id' => $ticket->id,
                'author_actor' => 'admin',
                'author_id' => $adminId,
                'body' => $body,
                'created_at' => now(),
            ]);

            if ($ticket->status === 'open') {
                $ticket->update(['status' => 'pending']);
            }

            $this->audit->log(
                action: 'ticket.reply',
                entityType: 'support_ticket',
                entityId: (string) $ticket->id,
                actorAdminId: $adminId,
            );

            return $message;
        });
    }

    public function close(SupportTicket $ticket, int $adminId): SupportTicket
    {
        $ticket->update(['status' => 'closed']);
        $this->audit->log(
            action: 'ticket.close',
            entityType: 'support_ticket',
            entityId: (string) $ticket->id,
            actorAdminId: $adminId,
        );

        return $ticket->refresh();
    }
}
