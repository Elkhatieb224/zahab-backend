<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\WalletTransaction;
use App\Services\Wallets\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class WalletController extends Controller
{
    use ApiResponses;

    public function show(Customer $customer, WalletService $wallets): JsonResponse
    {
        $user = $customer->user;
        $account = $wallets->ensureAccount($user);

        return $this->ok($this->payload($user->id, (string) $account->balance_sar));
    }

    public function adjust(Request $request, Customer $customer, WalletService $wallets): JsonResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:credit,debit'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:180'],
        ]);

        try {
            $account = $wallets->adjust(
                $customer->user,
                $data['direction'],
                (float) $data['amount_sar'],
                $data['direction'] === 'credit' ? 'إضافة رصيد' : 'خصم رصيد',
                (int) auth('admin')->id(),
                $data['reason'],
            );
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok($this->payload($customer->user_id, (string) $account->balance_sar));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $customerUserId, string $balance): array
    {
        $transactions = WalletTransaction::query()
            ->where('customer_user_id', $customerUserId)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'type' => $row->type,
                'amount_sar' => number_format((float) $row->amount_sar, 2, '.', ''),
                'title' => $row->title,
                'subtitle' => $row->subtitle,
                'created_at' => optional($row->created_at)?->toIso8601String(),
            ])->values();

        return [
            'balance_sar' => number_format((float) $balance, 2, '.', ''),
            'currency' => 'SAR',
            'transactions' => $transactions,
        ];
    }
}
