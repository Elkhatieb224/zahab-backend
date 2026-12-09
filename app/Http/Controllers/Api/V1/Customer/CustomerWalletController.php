<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Services\Wallets\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerWalletController extends Controller
{
    use ApiResponses;

    public function show(Request $request, WalletService $wallets): JsonResponse
    {
        $user = $request->user();
        if ($user->actor_type !== 'customer') {
            return $this->error('forbidden', 'Customer required', 403);
        }

        $account = $wallets->ensureAccount($user);
        $tx = WalletTransaction::query()
            ->where('customer_user_id', $user->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn ($row) => [
                'type' => $row->type,
                'amount_sar' => number_format((float) $row->amount_sar, 2, '.', ''),
                'title' => $row->title,
                'subtitle' => $row->subtitle,
                'created_at' => optional($row->created_at)?->toIso8601String(),
            ]);

        return $this->ok([
            'balance_sar' => number_format((float) $account->balance_sar, 2, '.', ''),
            'currency' => 'SAR',
            'transactions' => $tx,
        ]);
    }
}
