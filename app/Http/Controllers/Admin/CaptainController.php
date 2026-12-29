<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Captain;
use App\Models\DriverCompensationPlan;
use App\Models\DriverContract;
use App\Models\DriverShift;
use App\Models\DriverViolation;
use App\Models\InternalNote;
use App\Models\KycDocument;
use App\Models\ServiceArea;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Audit\AuditLogger;
use App\Services\Captains\CaptainService;
use App\Services\Captains\KycService;
use App\Services\Finance\SettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaptainController extends Controller
{
    public function index(Request $request): View
    {
        $query = Captain::query()
            ->with(['user', 'serviceArea', 'currentVehicle'])
            ->withExists(['assignments as is_on_trip' => fn ($a) => $a->where('status', 'active')])
            ->latest('user_id');

        if ($type = $request->string('driver_type')->toString()) {
            $query->where('driver_type', $type);
        }
        if ($status = $request->string('kyc_status')->toString()) {
            $query->where('kyc_status', $status);
        }
        if ($presence = $request->string('presence')->toString()) {
            $presence === 'on_trip'
                ? $query->whereHas('assignments', fn ($a) => $a->where('status', 'active'))
                : $query->where('presence', $presence);
        }
        if ($vehicle = $request->string('vehicle_class')->toString()) {
            $query->where('vehicle_class', $vehicle);
        }
        if ($area = $request->integer('service_area_id')) {
            $query->where('service_area_id', $area);
        }
        if ($q = trim($request->string('q')->toString())) {
            $query->where(function ($builder) use ($q) {
                $builder->where('full_name', 'like', "%{$q}%")
                    ->orWhere('national_id', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('phone', 'like', "%{$q}%"));
            });
        }

        $counts = [
            'total' => Captain::query()->count(),
            'company' => Captain::query()->where('driver_type', Captain::TYPE_COMPANY)->count(),
            'independent' => Captain::query()->where('driver_type', Captain::TYPE_INDEPENDENT)->count(),
            'pending_kyc' => Captain::query()
                ->where('driver_type', Captain::TYPE_INDEPENDENT)
                ->whereIn('kyc_status', ['submitted', 'in_review'])
                ->count(),
            'online' => Captain::query()->where('presence', 'online')->count(),
        ];

        return view('admin.captains.index', [
            'captains' => $query->paginate(25)->withQueryString(),
            'areas' => ServiceArea::query()->where('is_active', true)->orderBy('name_ar')->get(),
            'counts' => $counts,
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8'],
            'driver_type' => ['required', 'in:company,independent'],
            'vehicle_class' => ['required', 'in:bike,car'],
            'service_area_id' => ['nullable', 'exists:service_areas,id'],
            'national_id' => ['nullable', 'string', 'max:32'],
            'license_number' => ['nullable', 'string', 'max:64'],
            'license_expiry' => ['nullable', 'date'],
            'plate' => ['nullable', 'string', 'max:32'],
            'vehicle_details' => ['nullable', 'string', 'max:255'],
            'iban' => ['nullable', 'string', 'max:34'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'auto_approve' => ['nullable', 'boolean'],
        ]);

        if (User::query()->where('actor_type', 'captain')->where('phone', $data['phone'])->exists()) {
            return back()->withErrors('رقم الهاتف مسجل مسبقاً كسائق.');
        }

        $captain = DB::transaction(function () use ($data, $audit) {
            $user = User::query()->create([
                'actor_type' => 'captain',
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'password_hash' => Hash::make($data['password']),
                'status' => 'active',
            ]);

            $autoApprove = (bool) ($data['auto_approve'] ?? ($data['driver_type'] === Captain::TYPE_COMPANY));

            $captain = Captain::query()->create([
                'user_id' => $user->id,
                'full_name' => $data['full_name'],
                'driver_type' => $data['driver_type'],
                'service_area_id' => $data['service_area_id'] ?? null,
                'vehicle_class' => $data['vehicle_class'],
                'kyc_status' => $autoApprove ? 'approved' : 'submitted',
                'national_id' => $data['national_id'] ?? null,
                'license_number' => $data['license_number'] ?? null,
                'license_expiry' => $data['license_expiry'] ?? null,
                'presence' => 'offline',
                'approved_at' => $autoApprove ? now() : null,
            ]);

            if (! empty($data['plate'])) {
                Vehicle::query()->create([
                    'captain_user_id' => $user->id,
                    'vehicle_class' => $data['vehicle_class'],
                    'plate' => $data['plate'],
                    'details' => $data['vehicle_details'] ?? null,
                    'status' => $autoApprove ? 'approved' : 'pending',
                    'is_current' => true,
                ]);
            }

            if (! empty($data['iban'])) {
                BankAccount::query()->create([
                    'captain_user_id' => $user->id,
                    'iban' => $data['iban'],
                    'bank_name' => $data['bank_name'] ?? null,
                    'status' => 'pending_review',
                ]);
            }

            $audit->log(
                action: 'captain.create',
                entityType: 'captain',
                entityId: (string) $captain->user_id,
                after: $captain->only(['full_name', 'driver_type', 'vehicle_class', 'kyc_status', 'service_area_id']),
                actorAdminId: (int) auth('admin')->id(),
            );

            return $captain;
        });

        return redirect()->route('admin.captains.show', $captain)->with('status', 'تم إضافة السائق بنجاح.');
    }

    public function show(Captain $captain, SettlementService $settlements): View
    {
        $captain->load([
            'user',
            'serviceArea',
            'vehicles',
            'documents',
            'bankAccounts',
            'contracts.compensationPlans',
            'compensationPlans',
            'shifts' => fn ($q) => $q->latest('shift_date')->limit(20),
            'violations.recorder',
            'rewards' => fn ($q) => $q->latest('id')->limit(20),
            'deductions' => fn ($q) => $q->latest('id')->limit(20),
            'settlements' => fn ($q) => $q->latest('id')->limit(20),
            'payouts' => fn ($q) => $q->latest('id')->limit(20),
            'withdrawals' => fn ($q) => $q->latest('id')->limit(20),
            'assignments.order' => fn ($q) => $q->latest('id'),
            'internalNotes.author',
        ]);

        $statement = $settlements->driverStatement($captain);
        $areas = ServiceArea::query()->orderBy('name_ar')->get();

        return view('admin.captains.show', compact('captain', 'statement', 'areas'));
    }

    public function update(Request $request, Captain $captain, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'driver_type' => ['required', 'in:company,independent'],
            'vehicle_class' => ['required', 'in:bike,car'],
            'service_area_id' => ['nullable', 'exists:service_areas,id'],
            'national_id' => ['nullable', 'string', 'max:32'],
            'license_number' => ['nullable', 'string', 'max:64'],
            'license_expiry' => ['nullable', 'date'],
            'commission_override_type' => ['nullable', 'in:percent,fixed'],
            'commission_override_value' => ['nullable', 'numeric', 'min:0'],
        ]);

        $before = $captain->only(['full_name', 'driver_type', 'vehicle_class', 'service_area_id', 'commission_override_type', 'commission_override_value']);

        // Never store independent commission override on a company driver
        if ($data['driver_type'] === Captain::TYPE_COMPANY) {
            $data['commission_override_type'] = null;
            $data['commission_override_value'] = null;
        }

        $captain->update($data);

        $audit->log(
            action: 'captain.update',
            entityType: 'captain',
            entityId: (string) $captain->user_id,
            before: $before,
            after: $captain->only(['full_name', 'driver_type', 'vehicle_class', 'service_area_id', 'commission_override_type', 'commission_override_value']),
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم تحديث بيانات السائق.');
    }

    public function storeContract(Request $request, Captain $captain, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'contract_number' => ['nullable', 'string', 'max:64'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'plan_type' => ['required', 'in:monthly_salary,per_shift,per_hour,custom_contract,manual_settlement,independent_commission'],
            'base_amount_sar' => ['nullable', 'numeric', 'min:0'],
            'shift_rate_sar' => ['nullable', 'numeric', 'min:0'],
            'hourly_rate_sar' => ['nullable', 'numeric', 'min:0'],
            'commission_type' => ['nullable', 'in:percent,fixed'],
            'commission_value' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($captain, $data, $audit) {
            $adminId = (int) auth('admin')->id();
            $contract = DriverContract::query()->create([
                'captain_user_id' => $captain->user_id,
                'contract_number' => $data['contract_number'] ?: ('CNT-'.strtoupper(Str::random(8))),
                'driver_type' => $captain->driver_type ?: Captain::TYPE_INDEPENDENT,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'status' => 'active',
                'notes' => $data['notes'] ?? null,
                'approved_by_admin_id' => $adminId,
                'approved_at' => now(),
            ]);

            DriverCompensationPlan::query()
                ->where('captain_user_id', $captain->user_id)
                ->where('status', 'approved')
                ->update(['status' => 'archived']);

            DriverCompensationPlan::query()->create([
                'captain_user_id' => $captain->user_id,
                'contract_id' => $contract->id,
                'plan_type' => $data['plan_type'],
                'base_amount_sar' => $data['base_amount_sar'] ?? 0,
                'shift_rate_sar' => $data['shift_rate_sar'] ?? null,
                'hourly_rate_sar' => $data['hourly_rate_sar'] ?? null,
                'commission_type' => $captain->isIndependentDriver() ? ($data['commission_type'] ?? null) : null,
                'commission_value' => $captain->isIndependentDriver() ? ($data['commission_value'] ?? null) : null,
                'effective_from' => $data['start_date'],
                'effective_to' => $data['end_date'] ?? null,
                'status' => 'approved',
                'approved_by_admin_id' => $adminId,
                'approved_at' => now(),
            ]);

            $audit->log(
                action: 'driver.contract.create',
                entityType: 'captain',
                entityId: (string) $captain->user_id,
                after: ['contract_number' => $contract->contract_number, 'plan_type' => $data['plan_type']],
                actorAdminId: $adminId,
            );
        });

        return back()->with('status', 'تم حفظ العقد وخطة التعويض المعتمدة.');
    }

    public function storeShift(Request $request, Captain $captain, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'shift_date' => ['required', 'date'],
            'hours_worked' => ['required', 'numeric', 'min:0.5', 'max:24'],
            'status' => ['required', 'in:scheduled,active,completed,missed'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $shift = DriverShift::query()->create([
            'captain_user_id' => $captain->user_id,
            'service_area_id' => $captain->service_area_id,
            'shift_date' => $data['shift_date'],
            'hours_worked' => $data['hours_worked'],
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
            'created_by_admin_id' => (int) auth('admin')->id(),
        ]);

        $audit->log(
            action: 'driver.shift.create',
            entityType: 'driver_shift',
            entityId: (string) $shift->id,
            after: $shift->only(['captain_user_id', 'shift_date', 'hours_worked', 'status']),
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم تسجيل الوردية بنجاح.');
    }

    public function storeViolation(Request $request, Captain $captain, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'violation_type' => ['required', 'string', 'max:64'],
            'severity' => ['required', 'in:low,medium,high,critical'],
            'description' => ['required', 'string', 'max:1000'],
            'action_taken' => ['nullable', 'string', 'max:255'],
        ]);

        $violation = DriverViolation::query()->create(array_merge($data, [
            'captain_user_id' => $captain->user_id,
            'recorded_by_admin_id' => (int) auth('admin')->id(),
        ]));

        $audit->log(
            action: 'driver.violation.create',
            entityType: 'driver_violation',
            entityId: (string) $violation->id,
            after: $violation->only(['captain_user_id', 'violation_type', 'severity']),
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم تسجيل المخالفة.');
    }

    public function storeVehicle(Request $request, Captain $captain, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_class' => ['required', 'in:bike,car'],
            'plate' => ['required', 'string', 'max:32'],
            'details' => ['nullable', 'string', 'max:255'],
        ]);

        Vehicle::query()->where('captain_user_id', $captain->user_id)->update(['is_current' => false]);
        $vehicle = Vehicle::query()->create([
            'captain_user_id' => $captain->user_id,
            'vehicle_class' => $data['vehicle_class'],
            'plate' => $data['plate'],
            'details' => $data['details'] ?? null,
            'status' => 'approved',
            'is_current' => true,
        ]);

        $audit->log(
            action: 'driver.vehicle.link',
            entityType: 'vehicle',
            entityId: (string) $vehicle->id,
            after: $vehicle->only(['captain_user_id', 'vehicle_class', 'plate']),
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم ربط المركبة بالسائق.');
    }

    public function verifyBank(Request $request, Captain $captain, BankAccount $bankAccount, AuditLogger $audit): RedirectResponse
    {
        if ((int) $bankAccount->captain_user_id !== (int) $captain->user_id) {
            abort(404);
        }

        $data = $request->validate([
            'status' => ['required', 'in:verified,rejected'],
        ]);

        $bankAccount->update([
            'status' => $data['status'],
            'verified_by' => (int) auth('admin')->id(),
            'verified_at' => now(),
        ]);

        $audit->log(
            action: 'bank_account.'.$data['status'],
            entityType: 'bank_account',
            entityId: (string) $bankAccount->id,
            after: ['status' => $data['status']],
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم تحديث حالة الحساب البنكي.');
    }

    public function addNote(Request $request, Captain $captain, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        InternalNote::query()->create([
            'notable_type' => 'captain',
            'notable_id' => $captain->user_id,
            'body' => $data['body'],
            'admin_user_id' => (int) auth('admin')->id(),
        ]);

        $audit->log(
            action: 'captain.note.add',
            entityType: 'captain',
            entityId: (string) $captain->user_id,
            after: ['body' => $data['body']],
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تمت إضافة الملاحظة.');
    }

    public function approve(Captain $captain, CaptainService $service): RedirectResponse
    {
        try {
            $service->approve($captain, (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تمت الموافقة على الكابتن.');
    }

    public function reject(Request $request, Captain $captain, CaptainService $service): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $service->reject($captain, $data['reason'], auth('admin')->id());

        return back()->with('status', 'تم رفض الطلب.');
    }

    public function suspend(Request $request, Captain $captain, CaptainService $service): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $service->suspend($captain, $data['reason'] ?? null, auth('admin')->id());

        return back()->with('status', 'تم إيقاف الكابتن.');
    }

    public function activate(Captain $captain, AuditLogger $audit): RedirectResponse
    {
        $captain->update([
            'kyc_status' => 'approved',
            'suspended_at' => null,
            'kyc_reject_reason' => null,
            'approved_at' => $captain->approved_at ?? now(),
        ]);
        $captain->user->update(['status' => 'active', 'suspended_at' => null]);

        $audit->log(
            action: 'captain.activate',
            entityType: 'captain',
            entityId: (string) $captain->user_id,
            after: ['kyc_status' => 'approved'],
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم تفعيل حساب السائق.');
    }

    public function reviewDocument(Request $request, Captain $captain, KycDocument $document, KycService $kyc): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $kyc->reviewForCaptain($captain, $document, $data['decision'], (int) auth('admin')->id(), $data['note'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تحديث المستند.');
    }

    public function uploadDocument(Request $request, Captain $captain, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'doc_type' => ['required', 'in:national_id,license,vehicle_registration,iban_certificate,avatar,contract'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $file = $request->file('file');
        $key = $file->store('kyc/'.$captain->user_id, 'local');

        $doc = KycDocument::query()->create([
            'captain_user_id' => $captain->user_id,
            'doc_type' => $data['doc_type'],
            'storage_key' => $key,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'status' => 'pending',
        ]);

        $audit->log(
            action: 'captain.document.upload',
            entityType: 'kyc_document',
            entityId: (string) $doc->id,
            after: ['captain_user_id' => $captain->user_id, 'doc_type' => $data['doc_type']],
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم رفع المستند في التخزين الخاص الآمن.');
    }

    public function downloadDocument(Captain $captain, KycDocument $document): StreamedResponse
    {
        if ((int) $document->captain_user_id !== (int) $captain->user_id) {
            abort(404);
        }

        $key = (string) $document->storage_key;
        if (! str_starts_with($key, 'kyc/') || str_contains($key, '..') || ! Storage::disk('local')->exists($key)) {
            abort(404);
        }

        return Storage::disk('local')->download($key, $document->original_name ?: 'document');
    }
}
