<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Withdrawal;
use App\Services\Withdrawals\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class WithdrawalController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $query = Withdrawal::query()->latest('id');
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));

        return $this->paginated(
            $query->paginate($perPage)->through(fn (Withdrawal $w) => $this->present($w))
        );
    }

    public function decide(Request $request, Withdrawal $withdrawal, WithdrawalService $withdrawals): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $withdrawal = $withdrawals->decide(
                $withdrawal,
                $data['decision'],
                (int) auth('admin')->id(),
                $data['reason'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok($this->present($withdrawal));
    }

    public function markPaid(Request $request, Withdrawal $withdrawal, WithdrawalService $withdrawals): JsonResponse
    {
        $data = $request->validate([
            'bank_reference' => ['required', 'string', 'max:64'],
        ]);

        try {
            $withdrawal = $withdrawals->markPaid($withdrawal, $data['bank_reference'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok($this->present($withdrawal));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Withdrawal $withdrawal): array
    {
        return [
            'id' => $withdrawal->id,
            'captain_user_id' => $withdrawal->captain_user_id,
            'bank_account_id' => $withdrawal->bank_account_id,
            'amount_sar' => number_format((float) $withdrawal->amount_sar, 2, '.', ''),
            'currency' => 'SAR',
            'status' => $withdrawal->status,
            'bank_reference' => $withdrawal->bank_reference,
        ];
    }
}
