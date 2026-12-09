<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Services\Captains\KycService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CaptainKycController extends Controller
{
    use ApiResponses;

    public function show(Request $request): JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $captain->load(['documents', 'vehicles', 'bankAccounts']);

        return $this->ok([
            'kyc_status' => $captain->kyc_status,
            'kyc_reject_reason' => $captain->kyc_reject_reason,
            'vehicle_class' => $captain->vehicle_class,
            'national_id_last4' => $captain->national_id ? substr($captain->national_id, -4) : null,
            'documents' => $captain->documents->map(fn ($d) => [
                'id' => $d->id,
                'doc_type' => $d->doc_type,
                'status' => $d->status,
                'original_name' => $d->original_name,
                'review_note' => $d->review_note,
            ])->values(),
            'vehicles' => $captain->vehicles->map(fn ($v) => [
                'id' => $v->id,
                'vehicle_class' => $v->vehicle_class,
                'plate' => $v->plate,
                'details' => $v->details,
                'status' => $v->status,
                'is_current' => $v->is_current,
            ])->values(),
            'bank_accounts' => $captain->bankAccounts->map(fn ($b) => [
                'id' => $b->id,
                'iban_last4' => substr($b->iban, -4),
                'status' => $b->status,
                'bank_name' => $b->bank_name,
            ])->values(),
        ]);
    }

    public function store(Request $request, KycService $kyc): JsonResponse
    {
        $captain = $this->captain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        if ($captain->kyc_status !== 'draft') {
            return $this->error('invalid_state', 'Use resubmit when KYC is no longer a draft', 422);
        }

        return $this->persist($request, $kyc, $captain, false);
    }

    public function resubmit(Request $request, KycService $kyc): JsonResponse
    {
        $captain = $this->captain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        if (! in_array($captain->kyc_status, ['rejected', 'approved'], true)) {
            return $this->error('invalid_state', 'KYC can be resubmitted after rejection or when a change needs re-review', 422);
        }

        return $this->persist($request, $kyc, $captain, true);
    }

    private function captain(Request $request): Captain|JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        return $captain;
    }

    private function persist(Request $request, KycService $kyc, Captain $captain, bool $resubmit): JsonResponse
    {
        $data = $request->validate([
            'vehicle_class' => ['required', 'in:bike,car'],
            'national_id' => ['required', 'string', 'max:32'],
            'plate' => ['required', 'string', 'max:32'],
            'iban' => ['required', 'string', 'max:34'],
            'vehicle_details' => ['required', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'national_id_file' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
            'plate_proof' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
            'iban_proof' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
        ]);

        $files = [
            'national_id' => $request->file('national_id_file'),
            'plate_proof' => $request->file('plate_proof'),
            'iban_proof' => $request->file('iban_proof'),
        ];

        try {
            $captain = $kyc->submit($captain, $data, $files, $resubmit);
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok([
            'kyc_status' => $captain->kyc_status,
        ], 201);
    }
}
