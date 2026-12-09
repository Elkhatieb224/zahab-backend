<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Withdrawal;
use App\Services\Withdrawals\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainWithdrawalController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $rows = Withdrawal::query()
            ->where('captain_user_id', $captain->user_id)
            ->latest('id')
            ->paginate(min(100, max(1, (int) $request->input('per_page', 25))));

        return $this->paginated($rows->through(fn (Withdrawal $w) => $this->present($w)));
    }

    public function store(Request $request, WithdrawalService $withdrawals): JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $data = $request->validate([
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'bank_account_id' => ['nullable', 'integer'],
        ]);

        $bankQuery = BankAccount::query()->where('captain_user_id', $captain->user_id);
        $bank = isset($data['bank_account_id'])
            ? (clone $bankQuery)->whereKey($data['bank_account_id'])->first()
            : (clone $bankQuery)->where('status', 'verified')->latest('id')->first();

        if (! $bank) {
            return $this->error('invalid_state', 'Verified bank account is required', 422);
        }

        try {
            $withdrawal = $withdrawals->request($captain, $bank, (float) $data['amount_sar']);
        } catch (\Throwable $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok($this->present($withdrawal), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Withdrawal $withdrawal): array
    {
        return [
            'id' => $withdrawal->id,
            'amount_sar' => number_format((float) $withdrawal->amount_sar, 2, '.', ''),
            'currency' => 'SAR',
            'status' => $withdrawal->status,
            'bank_account_id' => $withdrawal->bank_account_id,
            'bank_reference' => $withdrawal->bank_reference,
        ];
    }
}
