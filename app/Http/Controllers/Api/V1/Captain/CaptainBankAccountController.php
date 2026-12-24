<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainBankAccountController extends Controller
{
    use ApiResponses;

    public function show(Request $request): JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $account = BankAccount::query()
            ->where('captain_user_id', $captain->user_id)
            ->latest('id')
            ->first();

        return $this->ok($account ? $this->present($account, $captain->full_name) : null);
    }

    public function update(Request $request): JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $data = $request->validate([
            'iban' => ['required', 'string', 'max:34'],
            'bank_name' => ['nullable', 'string', 'max:120'],
        ]);

        $iban = strtoupper((string) preg_replace('/\s+/', '', $data['iban']));
        $account = BankAccount::query()->updateOrCreate(
            ['captain_user_id' => $captain->user_id],
            [
                'iban' => $iban,
                'bank_name' => $data['bank_name'] ?? null,
                'status' => 'pending',
                'verified_by' => null,
                'verified_at' => null,
            ]
        );

        return $this->ok($this->present($account->fresh(), $captain->full_name));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(BankAccount $account, ?string $holder): array
    {
        return [
            'id' => $account->id,
            'iban' => $account->iban,
            'iban_last4' => substr((string) $account->iban, -4),
            'bank_name' => $account->bank_name,
            'account_holder' => $holder,
            'status' => $account->status,
        ];
    }
}
