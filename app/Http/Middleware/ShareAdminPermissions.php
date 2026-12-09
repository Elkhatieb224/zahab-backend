<?php

namespace App\Http\Middleware;

use App\Enums\OrderStatus;
use App\Models\Captain;
use App\Models\Dispute;
use App\Models\NotificationCampaign;
use App\Models\Order;
use App\Models\Withdrawal;
use App\Services\Notifications\AdminAlertService;
use App\Services\Rbac\PermissionResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class ShareAdminPermissions
{
    public function __construct(
        private readonly PermissionResolver $resolver,
        private readonly AdminAlertService $alerts,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $admin = auth('admin')->user();
        $perms = $admin ? $this->resolver->codesFor($admin) : [];
        View::share('adminPermissions', $perms);

        $inProgress = array_map(fn (OrderStatus $s) => $s->value, OrderStatus::inProgress());
        View::share('navBadges', [
            'orders' => Order::query()->whereIn('status', $inProgress)->count(),
            'captains' => Captain::query()
                ->where('driver_type', Captain::TYPE_INDEPENDENT)
                ->whereIn('kyc_status', ['submitted', 'in_review'])
                ->count(),
            'disputes' => Dispute::query()->whereIn('status', ['open', 'in_progress', 'escalated'])->count(),
            'withdrawals' => Withdrawal::query()->where('status', 'requested')->count(),
            'notifications' => NotificationCampaign::query()->whereIn('status', ['queued', 'failed'])->count(),
        ]);

        $alertData = $this->alerts->list($perms, null, 8);
        View::share('adminAlerts', $alertData['items']);
        View::share('adminAlertsCount', $alertData['total']);

        return $next($request);
    }
}
