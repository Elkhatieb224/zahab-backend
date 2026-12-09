<?php

namespace App\Services\Captains;

use App\Models\BankAccount;
use App\Models\Captain;
use App\Models\KycDocument;
use App\Models\Vehicle;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class KycService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile|null>  $files
     */
    public function submit(Captain $captain, array $data, array $files = [], bool $resubmit = false): Captain
    {
        if ($resubmit && ! in_array($captain->kyc_status, ['rejected', 'approved'], true)) {
            throw new InvalidArgumentException('KYC can be resubmitted after rejection or when a change needs re-review');
        }

        if (! $resubmit && $captain->kyc_status !== 'draft') {
            throw new InvalidArgumentException('KYC already submitted');
        }

        return DB::transaction(function () use ($captain, $data, $files, $resubmit) {
            $captain->fill([
                'national_id' => $data['national_id'] ?? $captain->national_id,
                'vehicle_class' => $data['vehicle_class'] ?? $captain->vehicle_class,
                'kyc_status' => 'submitted',
                'kyc_reject_reason' => null,
                'presence' => 'offline',
                'approved_at' => $resubmit ? null : $captain->approved_at,
            ])->save();

            if (! empty($data['plate']) || ! empty($data['vehicle_details'])) {
                Vehicle::query()
                    ->where('captain_user_id', $captain->user_id)
                    ->where('is_current', true)
                    ->update(['is_current' => false]);

                Vehicle::query()->create([
                    'captain_user_id' => $captain->user_id,
                    'vehicle_class' => $captain->vehicle_class,
                    'plate' => $data['plate'] ?? 'UNKNOWN',
                    'details' => $data['vehicle_details'] ?? null,
                    'status' => 'pending',
                    'is_current' => true,
                ]);
            }

            if (! empty($data['iban'])) {
                $iban = strtoupper((string) preg_replace('/\s+/', '', (string) $data['iban']));
                $match = BankAccount::query()
                    ->where('captain_user_id', $captain->user_id)
                    ->where('iban', $iban)
                    ->latest('id')
                    ->first();

                if (! $match) {
                    BankAccount::query()
                        ->where('captain_user_id', $captain->user_id)
                        ->where('status', 'verified')
                        ->update(['status' => 'rejected']);

                    BankAccount::query()->create([
                        'captain_user_id' => $captain->user_id,
                        'iban' => $iban,
                        'bank_name' => $data['bank_name'] ?? null,
                        'status' => 'pending_review',
                    ]);
                }
            }

            foreach ($files as $docType => $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }

                $key = $file->store('kyc/'.$captain->user_id, 'local');
                if ($key === false) {
                    throw new InvalidArgumentException('Could not store KYC document');
                }

                KycDocument::query()->create([
                    'captain_user_id' => $captain->user_id,
                    'doc_type' => $docType,
                    'storage_key' => $key,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'size_bytes' => $file->getSize(),
                    'status' => 'pending',
                ]);
            }

            $this->audit->log(
                action: $resubmit ? 'kyc.resubmit' : 'kyc.submit',
                entityType: 'captain',
                entityId: (string) $captain->user_id,
                after: ['kyc_status' => 'submitted'],
            );

            return $captain->fresh(['documents', 'vehicles', 'bankAccounts']);
        });
    }

    public function reviewForCaptain(Captain $captain, KycDocument $document, string $decision, int $adminId, ?string $note = null): KycDocument
    {
        if ((int) $document->captain_user_id !== (int) $captain->user_id) {
            throw new InvalidArgumentException('Document does not belong to this captain');
        }

        $normalized = match ($decision) {
            'approve', 'accept', 'accepted' => 'accepted',
            'reject', 'rejected' => 'rejected',
            default => throw new InvalidArgumentException('Invalid document decision'),
        };

        if ($captain->kyc_status === 'submitted') {
            $this->markInReview($captain, $adminId);
        }

        return $this->reviewDocument($document, $normalized, $adminId, $note);
    }

    public function reviewDocument(KycDocument $document, string $decision, int $adminId, ?string $note = null): KycDocument
    {
        if (! in_array($decision, ['accepted', 'rejected'], true)) {
            throw new InvalidArgumentException('Invalid document decision');
        }

        $document->fill([
            'status' => $decision,
            'review_note' => $note,
            'reviewed_by' => $adminId,
            'reviewed_at' => now(),
        ])->save();

        $this->audit->log(
            action: 'kyc.document.'.$decision,
            entityType: 'kyc_document',
            entityId: (string) $document->id,
            reason: $note,
            actorAdminId: $adminId,
        );

        return $document->refresh();
    }

    public function markInReview(Captain $captain, int $adminId): Captain
    {
        $captain->update(['kyc_status' => 'in_review']);
        $this->audit->log(
            action: 'captain.in_review',
            entityType: 'captain',
            entityId: (string) $captain->user_id,
            actorAdminId: $adminId,
        );

        return $captain->refresh();
    }
}
