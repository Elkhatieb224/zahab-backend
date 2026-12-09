<?php

namespace App\Services\Subscriptions;

use App\Models\Captain;
use App\Models\DriverSubscription;
use App\Models\SubscriptionPlan;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\LedgerService;
use App\Services\Policies\PolicyService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SubscriptionService
{
    public function __construct(
        private readonly PolicyService $policies,
        private readonly LedgerService $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function subscribe(Captain $captain, SubscriptionPlan $plan, int $adminId, ?string $paymentRef = null, bool $autoRenew = false): DriverSubscription
    {
        if (! $plan->is_active) {
            throw new InvalidArgumentException('Subscription plan is inactive.');
        }

        // Policy enforcement: never allow subscription on a driver type disabled by policy!
        if ($captain->isCompanyDriver()) {
            $allowed = (bool) $this->policies->rule('subscriptions_policy', 'enabled_for_company', false);
            if (! $allowed) {
                throw new InvalidArgumentException('Subscriptions are not enabled for Company Drivers under current policy.');
            }
        } else {
            $allowed = (bool) $this->policies->rule('subscriptions_policy', 'enabled_for_independent', true);
            if (! $allowed) {
                throw new InvalidArgumentException('Subscriptions are currently disabled for Independent Drivers under policy.');
            }
        }

        if ($plan->driver_type !== 'all' && $plan->driver_type !== ($captain->driver_type ?: Captain::TYPE_INDEPENDENT)) {
            throw new InvalidArgumentException('Plan driver type does not match target driver.');
        }

        return DB::transaction(function () use ($captain, $plan, $adminId, $paymentRef, $autoRenew) {
            $startsAt = now();
            $endsAt = $startsAt->copy()->addDays($plan->duration_days);

            $sub = DriverSubscription::query()->create([
                'captain_user_id' => $captain->user_id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'price_paid_sar' => $plan->price_sar,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'auto_renew' => $autoRenew,
                'payment_ref' => $paymentRef,
                'created_by_admin_id' => $adminId,
            ]);

            if ((float) $plan->price_sar > 0) {
                $this->ledger->post([
                    'idempotency_key' => 'subscription:'.$sub->id,
                    'category' => 'subscription_fee',
                    'account_scope' => 'platform',
                    'direction' => 'credit',
                    'amount_sar' => (float) $plan->price_sar,
                    'captain_user_id' => $captain->user_id,
                    'reference_type' => 'driver_subscription',
                    'reference_id' => $sub->id,
                    'description' => 'اشتراك سائق في باقة '.$plan->name_ar,
                    'created_by_admin_id' => $adminId,
                ]);
            }

            $this->audit->log(
                action: 'subscription.activate',
                entityType: 'driver_subscription',
                entityId: (string) $sub->id,
                after: $sub->only(['captain_user_id', 'plan_id', 'status', 'price_paid_sar', 'ends_at']),
                actorAdminId: $adminId,
            );

            return $sub;
        });
    }

    public function renew(DriverSubscription $sub, int $adminId, ?string $paymentRef = null): DriverSubscription
    {
        $sub->loadMissing(['captain', 'plan']);

        return DB::transaction(function () use ($sub, $adminId, $paymentRef) {
            $baseEnd = $sub->ends_at && $sub->ends_at->isFuture() ? $sub->ends_at : now();
            $newEnd = $baseEnd->copy()->addDays($sub->plan->duration_days);

            $sub->update([
                'status' => 'active',
                'ends_at' => $newEnd,
                'payment_ref' => $paymentRef ?? $sub->payment_ref,
            ]);

            if ((float) $sub->plan->price_sar > 0) {
                $this->ledger->post([
                    'idempotency_key' => 'subscription:renew:'.$sub->id.':'.$newEnd->timestamp,
                    'category' => 'subscription_fee',
                    'account_scope' => 'platform',
                    'direction' => 'credit',
                    'amount_sar' => (float) $sub->plan->price_sar,
                    'captain_user_id' => $sub->captain_user_id,
                    'reference_type' => 'driver_subscription',
                    'reference_id' => $sub->id,
                    'description' => 'تجديد اشتراك باقة '.$sub->plan->name_ar,
                    'created_by_admin_id' => $adminId,
                ]);
            }

            $this->audit->log(
                action: 'subscription.renew',
                entityType: 'driver_subscription',
                entityId: (string) $sub->id,
                after: ['status' => 'active', 'ends_at' => $newEnd->toIso8601String()],
                actorAdminId: $adminId,
            );

            return $sub->refresh();
        });
    }

    public function changeStatus(DriverSubscription $sub, string $status, int $adminId, ?string $reason = null): DriverSubscription
    {
        if (! in_array($status, ['active', 'paused', 'expired', 'cancelled'], true)) {
            throw new InvalidArgumentException('Invalid subscription status.');
        }

        $before = ['status' => $sub->status];
        $sub->update(['status' => $status]);

        $this->audit->log(
            action: 'subscription.status',
            entityType: 'driver_subscription',
            entityId: (string) $sub->id,
            before: $before,
            after: ['status' => $status],
            reason: $reason,
            actorAdminId: $adminId,
        );

        return $sub->refresh();
    }
}
