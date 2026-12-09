<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\DriverPayout;
use App\Models\DriverSettlement;
use App\Models\FinancialTransaction;
use App\Models\OperationalExpense;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\LedgerService;
use App\Services\Finance\RefundService;
use App\Services\Finance\SettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class FinanceController extends Controller
{
    public function index(Request $request, LedgerService $ledger): View
    {
        $tab = $request->string('tab')->toString() ?: 'overview';

        $summary = $ledger->platformSummary();

        $transactions = FinancialTransaction::query()
            ->with(['order', 'captain', 'creator'])
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')->toString()))
            ->when($request->filled('scope'), fn ($q) => $q->where('account_scope', $request->string('scope')->toString()))
            ->latest('id')
            ->paginate(25, ['*'], 'ledger_page')
            ->withQueryString();

        $companySettlements = DriverSettlement::query()
            ->with(['captain', 'payouts'])
            ->where('driver_type', Captain::TYPE_COMPANY)
            ->latest('id')
            ->limit(25)
            ->get();

        $independentSettlements = DriverSettlement::query()
            ->with(['captain', 'orders', 'payouts'])
            ->where('driver_type', Captain::TYPE_INDEPENDENT)
            ->latest('id')
            ->limit(25)
            ->get();

        $refunds = Refund::query()
            ->with(['order', 'customer'])
            ->latest('id')
            ->limit(25)
            ->get();

        $expenses = OperationalExpense::query()
            ->with('creator')
            ->latest('expense_date')
            ->limit(25)
            ->get();

        $payouts = DriverPayout::query()
            ->with(['captain', 'settlement'])
            ->latest('id')
            ->limit(25)
            ->get();

        $companyDrivers = Captain::query()->where('driver_type', Captain::TYPE_COMPANY)->orderBy('full_name')->get();
        $independentDrivers = Captain::query()->where('driver_type', Captain::TYPE_INDEPENDENT)->orderBy('full_name')->get();

        $cashSetting = Setting::query()->find('payment.cash_enabled');
        $cashPaymentEnabled = (bool) ($cashSetting?->value_json['enabled'] ?? true);

        return view('admin.finance.index', compact(
            'tab',
            'summary',
            'transactions',
            'companySettlements',
            'independentSettlements',
            'refunds',
            'expenses',
            'payouts',
            'companyDrivers',
            'independentDrivers',
            'cashPaymentEnabled',
        ));
    }

    public function toggleCashPayment(Request $request, AuditLogger $audit): RedirectResponse
    {
        $setting = Setting::query()->find('payment.cash_enabled');
        $current = (bool) ($setting?->value_json['enabled'] ?? true);
        $next = ! $current;

        Setting::query()->updateOrCreate(
            ['key' => 'payment.cash_enabled'],
            [
                'group' => 'payments',
                'label_ar' => 'تفعيل الدفع الكاش في تطبيق المستخدمين',
                'label_en' => 'Enable Cash Payment in Customer App',
                'value_json' => ['enabled' => $next],
                'is_secret' => false,
                'updated_by' => (int) auth('admin')->id(),
                'updated_at' => now(),
            ]
        );

        $audit->log(
            action: 'finance.cash_payment.toggled',
            entityType: 'setting',
            entityId: 'payment.cash_enabled',
            before: ['enabled' => $current],
            after: ['enabled' => $next],
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with(
            'status',
            $next
                ? 'تم تفعيل الدفع الكاش — سيظهر خيار الكاش في تطبيق المستخدمين.'
                : 'تم تعطيل الدفع الكاش — سيتم إخفاء خيار الكاش من تطبيق المستخدمين.'
        );
    }

    public function showSettlement(DriverSettlement $settlement): View
    {
        $settlement->load(['captain.user', 'orders.order', 'payouts', 'creator', 'approver']);

        return view('admin.finance.settlement_show', compact('settlement'));
    }

    public function reverseTransaction(Request $request, FinancialTransaction $transaction, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $ledger->reverse($transaction, $data['reason'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تسجيل قيد عكسي موثق في الدفتر المالي.');
    }

    public function createSettlement(Request $request, SettlementService $settlements): RedirectResponse
    {
        $data = $request->validate([
            'driver_type' => ['required', 'in:company,independent'],
            'captain_user_id' => ['required', 'exists:captains,user_id'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'manual_amount_sar' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $captain = Captain::query()->findOrFail($data['captain_user_id']);

        try {
            if ($data['driver_type'] === Captain::TYPE_COMPANY) {
                $settlements->createCompanySettlement(
                    $captain,
                    $data['period_start'],
                    $data['period_end'],
                    (int) auth('admin')->id(),
                    isset($data['manual_amount_sar']) && $data['manual_amount_sar'] !== '' ? (float) $data['manual_amount_sar'] : null,
                    $data['notes'] ?? null,
                );
            } else {
                $settlements->createIndependentSettlement(
                    $captain,
                    $data['period_start'],
                    $data['period_end'],
                    (int) auth('admin')->id(),
                    $data['notes'] ?? null,
                );
            }
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم إنشاء التسوية المالية بنجاح وبانتظار الاعتماد.');
    }

    public function approveSettlement(DriverSettlement $settlement, SettlementService $settlements): RedirectResponse
    {
        try {
            $settlements->approveSettlement($settlement, (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم اعتماد التسوية المالية.');
    }

    public function executePayout(Request $request, DriverSettlement $settlement, SettlementService $settlements): RedirectResponse
    {
        $data = $request->validate([
            'transfer_reference' => ['required', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $proofPath = $request->hasFile('proof')
            ? $request->file('proof')->store('payouts/'.$settlement->id, 'local')
            : null;

        try {
            $settlements->executePayout($settlement, $data['transfer_reference'], (int) auth('admin')->id(), $proofPath, $data['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تنفيذ الصرف وتسجيله في الدفتر المالي.');
    }

    public function requestRefund(Request $request, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'exists:orders,id'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'destination' => ['required', 'in:original_method,wallet'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $order = Order::query()->findOrFail($data['order_id']);

        try {
            $refunds->request($order, (float) $data['amount_sar'], $data['reason'], $data['destination'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تقديم طلب الاسترداد بنجاح.');
    }

    public function processRefund(Refund $refund, RefundService $refunds): RedirectResponse
    {
        try {
            $refunds->approveAndProcess($refund, (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم اعتماد وتنفيذ الاسترداد المالي.');
    }

    public function rejectRefund(Request $request, Refund $refund, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $refunds->reject($refund, $data['reason'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم رفض طلب الاسترداد.');
    }

    public function storeExpense(Request $request, LedgerService $ledger, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:180'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'expense_date' => ['required', 'date'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $adminId = (int) auth('admin')->id();
        $expense = OperationalExpense::query()->create(array_merge($data, ['created_by_admin_id' => $adminId]));

        $ledger->post([
            'idempotency_key' => 'expense:'.$expense->id,
            'category' => 'operational_expense',
            'account_scope' => 'platform',
            'direction' => 'debit',
            'amount_sar' => (float) $expense->amount_sar,
            'reference_type' => 'operational_expense',
            'reference_id' => $expense->id,
            'description' => 'مصروف تشغيلي: '.$expense->title,
            'created_by_admin_id' => $adminId,
        ]);

        $audit->log(
            action: 'expense.create',
            entityType: 'operational_expense',
            entityId: (string) $expense->id,
            after: $expense->only(['category', 'title', 'amount_sar', 'expense_date']),
            actorAdminId: $adminId,
        );

        return back()->with('status', 'تم تسجيل المصروف التشغيلي في الدفتر المالي.');
    }
}
