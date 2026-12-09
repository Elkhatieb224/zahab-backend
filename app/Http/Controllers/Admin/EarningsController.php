<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EarningEntry;
use App\Models\Withdrawal;
use Illuminate\View\View;

class EarningsController extends Controller
{
    public function index(): View
    {
        return view('admin.earnings.index', [
            'earnings' => EarningEntry::query()->latest('id')->paginate(25, ['*'], 'earnings_page'),
            'withdrawals' => Withdrawal::query()->latest('id')->paginate(25, ['*'], 'withdrawals_page'),
        ]);
    }
}
