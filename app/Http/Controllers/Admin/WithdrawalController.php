<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\Withdrawal;
use App\Services\Audit\AuditLogger;
use App\Services\Withdrawals\WithdrawalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class WithdrawalController extends Controller
{
    public function index(): View
    {
        return view('admin.withdrawals.index', [
            'withdrawals' => Withdrawal::query()->with(['captain', 'bankAccount'])->latest('id')->paginate(25),
            'minWithdrawalSar' => (float) PlatformSetting::getValue('min_withdrawal_sar', '50.00'),
        ]);
    }

    public function updateMinAmount(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'min_withdrawal_sar' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);

        $before = PlatformSetting::getValue('min_withdrawal_sar', '50.00');
        $after = number_format((float) $data['min_withdrawal_sar'], 2, '.', '');

        PlatformSetting::setValue(
            key: 'min_withdrawal_sar',
            value: $after,
            group: 'finance',
            type: 'number',
            adminId: (int) auth('admin')->id(),
        );

        $audit->log(
            action: 'withdrawal.min_amount.update',
            entityType: 'platform_setting',
            entityId: 'min_withdrawal_sar',
            before: ['min_withdrawal_sar' => $before],
            after: ['min_withdrawal_sar' => $after],
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', "تم تحديث الحد الأدنى للسحب إلى {$after} ر.س بنجاح.");
    }

    public function decide(Request $request, Withdrawal $withdrawal, WithdrawalService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $service->decide($withdrawal, $data['decision'], (int) auth('admin')->id(), $data['reason'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تحديث طلب السحب.');
    }

    public function markPaid(Request $request, Withdrawal $withdrawal, WithdrawalService $service): RedirectResponse
    {
        $data = $request->validate([
            'bank_reference' => ['required', 'string', 'max:64'],
        ]);

        try {
            $service->markPaid($withdrawal, $data['bank_reference'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تعليم السحب كمدفوع.');
    }
}
