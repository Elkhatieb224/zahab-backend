<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\DriverDeduction;
use App\Models\Order;
use App\Models\OrderReceipt;
use App\Models\ServiceArea;
use App\Models\Setting;
use App\Services\Orders\OrderService;
use App\Services\Rewards\RewardPenaltyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $query = Order::query()
            ->with(['customerProfile.user', 'assignment.captain.captain', 'serviceArea'])
            ->latest('id');

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($service = $request->string('service_type')->toString()) {
            $query->where('service_type', $service);
        }
        if ($area = $request->integer('service_area_id')) {
            $query->where('service_area_id', $area);
        }
        if ($paymentMethod = $request->string('payment_method')->toString()) {
            $query->where('payment_method', $paymentMethod);
        }
        if ($paymentStatus = $request->string('payment_status')->toString()) {
            $query->where('payment_status', $paymentStatus);
        }
        if ($driverType = $request->string('driver_type')->toString()) {
            $query->whereHas('assignment.captain.captain', fn ($c) => $c->where('driver_type', $driverType));
        }
        if ($request->boolean('disputed_only')) {
            $query->where('is_disputed', true);
        }
        if ($from = $request->string('from')->toString()) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->string('to')->toString()) {
            $query->whereDate('created_at', '<=', $to);
        }
        if ($minAmount = $request->input('min_amount')) {
            $query->where('total_paid_sar', '>=', (float) $minAmount);
        }
        if ($maxAmount = $request->input('max_amount')) {
            $query->where('total_paid_sar', '<=', (float) $maxAmount);
        }
        if ($q = trim($request->string('q')->toString())) {
            $query->where(function ($builder) use ($q) {
                $builder->where('public_id', 'like', "%{$q}%")
                    ->orWhere('title', 'like', "%{$q}%")
                    ->orWhereHas('customerProfile', fn ($c) => $c->where('full_name', 'like', "%{$q}%"))
                    ->orWhereHas('assignment.captain.captain', fn ($c) => $c->where('full_name', 'like', "%{$q}%"));
            });
        }

        $perPageParam = $request->string('per_page')->toString() ?: '10';
        $totalCount = (clone $query)->count();
        $perPage = match ($perPageParam) {
            '10' => 10,
            '20' => 20,
            '30' => 30,
            'all' => max(1, $totalCount),
            default => 10,
        };

        return view('admin.orders.index', [
            'orders' => $query->paginate($perPage)->withQueryString(),
            'areas' => ServiceArea::query()->orderBy('name_ar')->get(),
            'perPageParam' => in_array($perPageParam, ['10', '20', '30', 'all'], true) ? $perPageParam : '10',
        ]);
    }

    public function show(Order $order): View
    {
        $order->load([
            'customerProfile.user',
            'serviceArea',
            'offers.captain.captain',
            'assignment.captain.captain',
            'invoice.lines',
            'items',
            'receipts',
            'payments',
            'refunds',
            'statusHistories',
            'latestLocation',
            'tripPoints',
            'searchAttempts.recipients.captainProfile',
            'messages',
            'ratings',
            'disputes',
            'tickets',
            'financialTransactions',
        ]);

        $approvedDrivers = Captain::query()
            ->where('kyc_status', 'approved')
            ->orderBy('full_name')
            ->get();

        $staleSetting = Setting::query()->find('orders.stale_location_minutes');
        $staleMinutes = (int) ($staleSetting?->value_json['value'] ?? 10);
        $latestLocation = $order->latestLocation;
        $isLocationStale = $latestLocation
            && in_array($order->status, ['offerSelected', 'pickedUp', 'onTheWay'], true)
            && $latestLocation->recorded_at->lt(now()->subMinutes($staleMinutes));

        $mapsKey = Setting::query()->find('maps.google_api_key')?->getSecretValue();

        $cancellationDeductions = DriverDeduction::query()
            ->where('order_id', $order->id)
            ->latest('id')
            ->get();

        return view('admin.orders.show', compact(
            'order',
            'approvedDrivers',
            'latestLocation',
            'isLocationStale',
            'staleMinutes',
            'mapsKey',
            'cancellationDeductions',
        ));
    }

    public function deductCancellation(Request $request, Order $order, RewardPenaltyService $penalties): RedirectResponse
    {
        if ($order->status !== 'cancelled' || $order->cancelled_by_actor !== 'captain') {
            return back()->withErrors('الخصم من نافذة الإلغاء متاح فقط عندما يلغي السائق الطلب.');
        }

        $captainUserId = (int) ($order->cancelled_by_user_id ?: $order->assignment?->captain_user_id);
        if ($captainUserId < 1) {
            return back()->withErrors('لا يوجد سائق مرتبط بهذا الإلغاء.');
        }

        $data = $request->validate([
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:48'],
        ]);

        try {
            $penalties->createDeductions(
                [
                    'category' => $data['category'] ?: 'operational_violation',
                    'calc_type' => 'fixed',
                    'amount_sar' => $data['amount_sar'],
                    'reason' => $data['reason'],
                    'order_id' => $order->id,
                ],
                [$captainUserId],
                (int) auth('admin')->id(),
                true,
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم توقيع الخصم على السائق وترحيله للدفتر.');
    }

    public function cancel(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
        ]);

        try {
            $orders->cancel(
                order: $order,
                actor: 'admin',
                reason: $data['reason'],
                adminId: (int) auth('admin')->id(),
                force: true,
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم إلغاء الطلب وتوثيق السبب.');
    }

    public function forceStatus(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $orders->transition(
                order: $order,
                to: OrderStatus::from($data['status']),
                adminId: (int) auth('admin')->id(),
                reason: $data['reason'],
                force: true,
            );
        } catch (\Throwable $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تحديث حالة الطلب وتسجيل التغيير في سجل الحالات.');
    }

    public function reassign(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'captain_user_id' => ['required', 'exists:captains,user_id'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $captain = Captain::query()->findOrFail($data['captain_user_id']);

        try {
            $orders->reassign($order, $captain, (int) auth('admin')->id(), $data['reason']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم إعادة إسناد الطلب للسائق بنجاح.');
    }

    public function reconcile(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'purchases_amount_sar' => ['required', 'numeric', 'min:0'],
            'delivery_fee_sar' => ['required', 'numeric', 'min:0'],
            'discount_sar' => ['nullable', 'numeric', 'min:0'],
            'tax_sar' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $orders->reconcilePurchases(
            $order,
            (float) $data['purchases_amount_sar'],
            (float) $data['delivery_fee_sar'],
            (float) ($data['discount_sar'] ?? 0),
            (float) ($data['tax_sar'] ?? 0),
            (int) auth('admin')->id(),
            $data['notes'] ?? null,
        );

        return back()->with('status', 'تمت مطابقة قيمة المشتريات والتوصيل وتحديث حالة المطابقة.');
    }

    public function storeReceipt(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'receipt_type' => ['required', 'in:purchase,payment,delivery_proof'],
            'amount_sar' => ['required', 'numeric', 'min:0'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $storageKey = null;
        if ($request->hasFile('file')) {
            $storageKey = $request->file('file')->store('receipts/'.$order->id, 'local');
        }

        OrderReceipt::query()->create([
            'order_id' => $order->id,
            'receipt_type' => $data['receipt_type'],
            'amount_sar' => $data['amount_sar'],
            'reference_number' => $data['reference_number'] ?? null,
            'storage_key' => $storageKey,
            'verified_status' => 'verified',
            'verified_by_admin_id' => (int) auth('admin')->id(),
            'verified_at' => now(),
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('status', 'تم تسجيل الإيصال وربطه بالطلب.');
    }

    public function recordLocation(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        try {
            $orders->recordLocation($order, (float) $data['lat'], (float) $data['lng']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تحديث إحداثيات التتبع اللحظي.');
    }
}
