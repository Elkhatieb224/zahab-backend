<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\KycDocument;
use App\Services\Captains\CaptainService;
use App\Services\Captains\KycService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CaptainController extends Controller
{
    use ApiResponses;

    public function approve(Captain $captain, CaptainService $captains): JsonResponse
    {
        try {
            $captain = $captains->approve($captain, (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok([
            'user_id' => $captain->user_id,
            'kyc_status' => $captain->kyc_status,
            'approved_at' => optional($captain->approved_at)?->toIso8601String(),
        ]);
    }

    public function reject(Request $request, Captain $captain, CaptainService $captains): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $captain = $captains->reject($captain, $data['reason'], (int) auth('admin')->id());

        return $this->ok([
            'user_id' => $captain->user_id,
            'kyc_status' => $captain->kyc_status,
            'kyc_reject_reason' => $captain->kyc_reject_reason,
        ]);
    }

    public function reviewDocument(Request $request, Captain $captain, KycDocument $document, KycService $kyc): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject,accept,accepted,rejected'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $document = $kyc->reviewForCaptain(
                $captain,
                $document,
                $data['decision'],
                (int) auth('admin')->id(),
                $data['note'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            if (str_contains($e->getMessage(), 'does not belong')) {
                return $this->error('not_found', 'Document not found', 404);
            }

            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok([
            'id' => $document->id,
            'doc_type' => $document->doc_type,
            'status' => $document->status,
            'review_note' => $document->review_note,
        ]);
    }
}
