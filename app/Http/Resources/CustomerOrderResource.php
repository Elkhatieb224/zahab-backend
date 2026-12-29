<?php

namespace App\Http\Resources;

use App\Services\Dispatch\OrderDispatchService;
use App\Services\Orders\OrderService;
use Illuminate\Http\Request;

/**
 * An order as its own customer sees it: search progress, but never the captain's position.
 */
class CustomerOrderResource extends OrderResource
{
    public const RELATIONS = ['assignment.captainProfile', 'customerProfile', 'latestSearchAttempt'];

    public function toArray(Request $request): array
    {
        $attempt = $this->latestSearchAttempt;

        return [
            ...array_diff_key(parent::toArray($request), ['latest_location' => true]),
            'search' => [
                'attempt_no' => $attempt?->attempt_no,
                'status' => $attempt?->status,
                'outcome' => $this->status === 'cancelled' ? $this->cancel_reason : null,
                'message' => OrderService::cancelMessage($this->resource),
                'expires_at' => $attempt?->isSearching() ? $attempt->expires_at?->toIso8601String() : null,
                'can_resend' => OrderDispatchService::canResend($this->resource),
            ],
        ];
    }
}
