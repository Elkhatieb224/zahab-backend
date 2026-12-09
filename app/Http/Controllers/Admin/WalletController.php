<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\Wallets\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class WalletController extends Controller
{
    public function index(Request $request): View
    {
        $wallets = WalletAccount::query()
            ->with(['customer.customer'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim($request->string('q')->toString());
                $q->whereHas('customer', fn ($u) => $u->where('phone', 'like', "%{$term}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$term}%")));
            })
            ->orderByDesc('balance_sar')
            ->paginate(25, ['*'], 'wallets_page')
            ->withQueryString();

        $transactions = WalletTransaction::query()
            ->with('customer.customer')
            ->latest('id')
            ->paginate(25, ['*'], 'tx_page')
            ->withQueryString();

        $totals = [
            'total_balance' => number_format((float) WalletAccount::query()->sum('balance_sar'), 2, '.', ''),
            'total_credits' => number_format((float) WalletTransaction::query()->where('type', 'credit')->sum('amount_sar'), 2, '.', ''),
            'total_debits' => number_format((float) WalletTransaction::query()->where('type', 'debit')->sum('amount_sar'), 2, '.', ''),
            'accounts_count' => WalletAccount::query()->count(),
        ];

        $maxAdjustment = (float) (Setting::query()->find('wallet.max_single_adjustment_sar')?->value_json['value'] ?? 2000);
        $customers = Customer::query()->with('user')->orderBy('full_name')->limit(200)->get();

        return view('admin.wallets.index', compact('wallets', 'transactions', 'totals', 'maxAdjustment', 'customers'));
    }

    public function adjust(Request $request, WalletService $wallets): RedirectResponse
    {
        $maxAdjustment = (float) (Setting::query()->find('wallet.max_single_adjustment_sar')?->value_json['value'] ?? 2000);

        $data = $request->validate([
            'customer_user_id' => ['required', 'exists:customers,user_id'],
            'direction' => ['required', 'in:credit,debit'],
            'amount_sar' => ['required', 'numeric', 'min:0.01', 'max:'.$maxAdjustment],
            'reason' => ['required', 'string', 'max:180'],
        ]);

        $customer = Customer::query()->with('user')->findOrFail($data['customer_user_id']);

        try {
            $wallets->adjust(
                $customer->user,
                $data['direction'],
                (float) $data['amount_sar'],
                $data['direction'] === 'credit' ? 'تسوية إيداع محفظة' : 'تسوية خصم محفظة',
                (int) auth('admin')->id(),
                $data['reason'],
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تنفيذ عملية المحفظة وتوثيقها في الدفتر المالي.');
    }
}
