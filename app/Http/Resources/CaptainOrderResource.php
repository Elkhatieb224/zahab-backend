<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * An order as its assigned captain sees it: only what the delivery needs.
 */
class CaptainOrderResource extends OrderResource
{
    public const RELATIONS = ['assignment.captainProfile', 'customerProfile.user', 'invoice'];

    public function toArray(Request $request): array
    {
        $order = array_diff_key(parent::toArray($request), array_flip(['latest_location', 'offers', 'offers_count', 'coupon_code']));

        // The phone is for the order being carried out, not for a queued or finished one.
        $isActive = $this->currentAssignment()?->status === 'active' && ! in_array($this->status, ['delivered', 'cancelled'], true);
        $order['customer'] = [
            'name' => $this->customerProfile?->full_name,
            'phone' => $isActive ? $this->customerProfile?->user?->phone : null,
        ];
        $wait = max(1, (int) config('zahab.delivery_code_skip_after_minutes', 5));
        $order['delivery_code_skippable'] = $isActive
            && $this->payment_status === 'captured'
            && $this->status === 'onTheWay'
            && $this->status_changed_at !== null
            && $this->status_changed_at->lte(now()->subMinutes($wait));

        return $order;
    }
}
