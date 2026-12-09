<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Dispute;
use App\Models\InternalNote;
use App\Models\Rating;
use App\Services\Audit\AuditLogger;
use App\Services\Wallets\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $query = Customer::query()
            ->with(['user', 'wallet', 'serviceArea'])
            ->withCount('orders')
            ->latest('user_id');

        if ($q = trim($request->string('q')->toString())) {
            $query->where(function ($builder) use ($q) {
                $builder->where('full_name', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('phone', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%"));
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->whereHas('user', fn ($u) => $u->where('status', $status));
        }

        if ($from = $request->string('registered_from')->toString()) {
            $query->whereHas('user', fn ($u) => $u->whereDate('created_at', '>=', $from));
        }

        if ($to = $request->string('registered_to')->toString()) {
            $query->whereHas('user', fn ($u) => $u->whereDate('created_at', '<=', $to));
        }

        if ($request->string('activity')->toString() === 'active_30d') {
            $query->whereHas('user', fn ($u) => $u->where('last_login_at', '>=', now()->subDays(30)));
        } elseif ($request->string('activity')->toString() === 'inactive') {
            $query->whereHas('user', fn ($u) => $u->whereNull('last_login_at')->orWhere('last_login_at', '<', now()->subDays(30)));
        }

        return view('admin.customers.index', [
            'customers' => $query->paginate(25)->withQueryString(),
        ]);
    }

    public function show(Customer $customer): View
    {
        $customer->load([
            'user.notifications' => fn ($q) => $q->latest('id')->limit(20),
            'user.supportTickets' => fn ($q) => $q->latest('id')->limit(15),
            'serviceArea',
            'addresses',
            'wallet',
            'walletTransactions' => fn ($q) => $q->latest('id')->limit(25),
            'payments' => fn ($q) => $q->latest('id')->limit(25),
            'couponUsages.coupon',
            'orders' => fn ($q) => $q->latest('id')->limit(25),
            'internalNotes.author',
        ]);

        $orderIds = $customer->orders()->pluck('id');
        $ratings = Rating::query()->whereIn('order_id', $orderIds)->latest('id')->limit(20)->get();
        $disputes = Dispute::query()->where('complainant_user_id', $customer->user_id)->latest('id')->limit(20)->get();

        $summary = [
            'orders_total' => $customer->orders()->count(),
            'orders_completed' => $customer->orders()->where('status', 'delivered')->count(),
            'orders_cancelled' => $customer->orders()->where('status', 'cancelled')->count(),
            'total_paid_sar' => number_format((float) $customer->payments()->where('status', 'captured')->sum('amount_sar'), 2, '.', ''),
            'total_purchases_sar' => number_format((float) $customer->orders()->sum('purchases_amount_sar'), 2, '.', ''),
            'total_delivery_sar' => number_format((float) $customer->orders()->sum('delivery_fee_sar'), 2, '.', ''),
            'wallet_balance_sar' => number_format((float) ($customer->wallet?->balance_sar ?? 0), 2, '.', ''),
            'coupons_used' => $customer->couponUsages()->count(),
        ];

        return view('admin.customers.show', compact('customer', 'ratings', 'disputes', 'summary'));
    }

    public function updateStatus(Request $request, Customer $customer, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,suspended,banned'],
            'reason' => ['required_unless:status,active', 'nullable', 'string', 'max:500'],
        ]);

        $user = $customer->user;
        $before = $user->only(['status', 'status_reason']);

        $user->update([
            'status' => $data['status'],
            'status_reason' => $data['status'] === 'active' ? null : ($data['reason'] ?? null),
            'suspended_at' => $data['status'] === 'active' ? null : now(),
            'token_version' => $data['status'] === 'active' ? $user->token_version : ($user->token_version + 1),
        ]);

        if ($data['status'] !== 'active') {
            $user->tokens()->delete();
        }

        $audit->log(
            action: 'customer.status.'.$data['status'],
            entityType: 'customer',
            entityId: (string) $customer->user_id,
            before: $before,
            after: $user->only(['status', 'status_reason']),
            reason: $data['reason'] ?? null,
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم تحديث حالة حساب العميل وتسجيل السبب.');
    }

    public function updateContact(Request $request, Customer $customer, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $before = [
            'full_name' => $customer->full_name,
            'email' => $customer->user->email,
            'phone' => $customer->user->phone,
        ];

        $customer->update(['full_name' => $data['full_name']]);
        $customer->user->update([
            'email' => $data['email'] ?: null,
            'phone' => $data['phone'],
        ]);

        $audit->log(
            action: 'customer.contact.update',
            entityType: 'customer',
            entityId: (string) $customer->user_id,
            before: $before,
            after: $data,
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم تحديث بيانات الاتصال بنجاح.');
    }

    public function addNote(Request $request, Customer $customer, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);

        InternalNote::query()->create([
            'notable_type' => 'customer',
            'notable_id' => $customer->user_id,
            'body' => $data['body'],
            'admin_user_id' => (int) auth('admin')->id(),
        ]);

        $audit->log(
            action: 'customer.note.add',
            entityType: 'customer',
            entityId: (string) $customer->user_id,
            after: ['body' => $data['body']],
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم إضافة الملاحظة الداخلية.');
    }

    public function adjustWallet(Request $request, Customer $customer, WalletService $wallets): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:credit,debit'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:180'],
        ]);

        try {
            $wallets->adjust(
                $customer->user,
                $data['direction'],
                (float) $data['amount_sar'],
                $data['direction'] === 'credit' ? 'إضافة رصيد' : 'خصم رصيد',
                (int) auth('admin')->id(),
                $data['reason'],
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تعديل المحفظة.');
    }
}
