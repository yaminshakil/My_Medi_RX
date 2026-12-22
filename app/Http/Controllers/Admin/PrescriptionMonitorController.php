<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Prescription;
use App\Models\PrescriptionFlag;
use App\Models\PrescriptionScan;
use App\Models\User;
use App\Services\Admin\AuditTrail;
use App\Services\Admin\PrescriptionMonitor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every prescription on the platform, its history, and the ones worth a second look.
 */
class PrescriptionMonitorController extends Controller
{
    public function __construct(private readonly PrescriptionMonitor $monitor) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search'  => ['nullable', 'string', 'max:100'],
            'status'  => ['nullable', Rule::in(['draft', 'issued', 'completed', 'cancelled', 'deleted'])],
            'flagged' => ['nullable', Rule::in(['open', 'any'])],
            'from'    => ['nullable', 'date'],
            'to'      => ['nullable', 'date'],
        ]);
        $this->monitor->scanIfStale();
        $search = $filters['search'] ?? null;
        $status = $filters['status'] ?? null;

        return Inertia::render('Admin/PrescriptionMonitor/Index', [
            'prescriptions' => Prescription::withTrashed()
                ->with(['patient' => fn ($query) => $query->withTrashed()->select('id', 'name', 'patient_number'), 'doctor' => fn ($query) => $query->select('id', 'name')->without('profileImage')])
                ->withCount('medications')
                ->with(['flags' => fn ($query) => $query->select('id', 'prescription_id', 'rule', 'severity', 'status')])
                ->when($search, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('prescription_number', 'like', "%{$search}%")
                    ->orWhereHas('doctor', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('patient', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))))
                ->when($status === 'deleted', fn (Builder $query) => $query->onlyTrashed())
                ->when($status && $status !== 'deleted', fn (Builder $query) => $query->whereNull('deleted_at')->where('status', $status))
                ->when($filters['flagged'] ?? null, fn (Builder $query, string $flagged) => $query->whereHas('flags', fn (Builder $query) => $query->when($flagged === 'open', fn (Builder $query) => $query->where('status', 'open'))))
                ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->whereDate('created_at', '>=', $from))
                ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->whereDate('created_at', '<=', $to))
                ->latest('id')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Prescription $prescription): array => [
                    'id'         => $prescription->id,
                    'number'     => $prescription->prescription_number,
                    'patient'    => $prescription->patient?->name,
                    'doctor'     => $prescription->doctor?->name,
                    'medicines'  => $prescription->medications_count,
                    'status'     => $prescription->trashed() ? 'deleted' : $prescription->status,
                    'flags'      => $prescription->flags->map->only(['id', 'rule', 'severity', 'status']),
                    'created_at' => $prescription->created_at?->toIso8601String(),
                ]),
            'filters' => $filters,
            'summary' => [
                'today'     => Prescription::query()->whereDate('created_at', today())->count(),
                'month'     => Prescription::query()->where('created_at', '>=', now()->startOfMonth())->count(),
                'openFlags' => PrescriptionFlag::query()->where('status', 'open')->count(),
                'highFlags' => PrescriptionFlag::query()->where('status', 'open')->where('severity', 'high')->count(),
            ],
        ]);
    }

    public function show(Prescription $prescription): Response
    {
        $prescription->load(['patient' => fn ($query) => $query->withTrashed(), 'doctor.doctor', 'medications.medicine:id,brand_name,generic_name', 'flags.reviewer']);
        // Reading somebody's prescription is itself worth a record.
        AuditTrail::describe("Looked at prescription {$prescription->prescription_number}", $prescription);

        $scans = PrescriptionScan::query()->where('prescription_id', $prescription->id)->latest('id')->limit(50)->get();
        $names = User::query()->whereKey($scans->pluck('user_id')->filter())->pluck('name', 'id');

        return Inertia::render('Admin/PrescriptionMonitor/Show', [
            'prescription' => [
                'id'         => $prescription->id,
                'number'     => $prescription->prescription_number,
                'status'     => $prescription->trashed() ? 'deleted' : $prescription->status,
                'created_at' => $prescription->created_at?->toIso8601String(),
                'diagnosis'  => $prescription->diagnosis,
                'patient'    => $prescription->patient?->only(['name', 'patient_number', 'age', 'gender']),
                'doctor'     => $prescription->doctor === null ? null : [
                    'name'            => $prescription->doctor->name,
                    'registration_no' => $prescription->doctor->doctor?->registration_no,
                    'approved'        => (bool) $prescription->doctor->doctor?->isApproved(),
                ],
                'medicines' => $prescription->medications->map(fn ($item): array => [
                    'id'       => $item->id,
                    'name'     => $item->medicine?->brand_name ?? '—',
                    'generic'  => $item->medicine?->generic_name,
                    'strength' => $item->strength,
                    'dosage'   => $item->dosage,
                    'duration' => $item->duration,
                ]),
                'flags' => $prescription->flags->map(fn (PrescriptionFlag $flag): array => [
                    ...$flag->only(['id', 'rule', 'severity', 'reason', 'status', 'review_note']),
                    'reviewer'    => $flag->reviewer?->name,
                    'reviewed_at' => $flag->reviewed_at?->toIso8601String(),
                ]),
            ],
            'history' => AuditLog::query()
                ->where('subject_type', 'Prescription')->where('subject_id', (string) $prescription->id)
                ->latest('id')->limit(100)
                ->get(['id', 'action', 'user_name', 'details', 'created_at'])
                ->map(fn (AuditLog $log): array => ['key' => "log-{$log->id}", 'action' => $log->action, 'person' => $log->user_name, 'fields' => $log->details['fields'] ?? [], 'at' => $log->created_at?->toIso8601String()])
                ->concat($scans->map(fn (PrescriptionScan $scan): array => ['key' => "scan-{$scan->id}", 'action' => "QR scanned ({$scan->source})", 'person' => $names[$scan->user_id] ?? null, 'fields' => [], 'at' => $scan->created_at?->toIso8601String()]))
                ->sortByDesc('at')->values(),
        ]);
    }

    public function scan(): RedirectResponse
    {
        $found = $this->monitor->scan();

        return back()->with('success', $found === 0 ? 'Checked. Nothing new was found.' : "Checked. {$found} new prescription flags were found.");
    }

    public function flag(Request $request, Prescription $prescription): RedirectResponse
    {
        $data = $request->validate([
            'severity' => ['required', Rule::in(['low', 'medium', 'high'])],
            'reason'   => ['required', 'string', 'max:500'],
        ]);

        PrescriptionFlag::query()->updateOrCreate(
            ['prescription_id' => $prescription->id, 'rule' => 'manual'],
            [...$data, 'status' => 'open', 'created_by' => $request->user()->id, 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null],
        );
        AuditTrail::describe("Flagged prescription {$prescription->prescription_number}", $prescription);

        return back()->with('success', 'Prescription flagged.');
    }

    public function review(Request $request, PrescriptionFlag $flag): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'dismissed', 'open'])],
            'note'   => ['nullable', 'string', 'max:1000'],
        ]);
        $isOpen = $data['status'] === 'open';

        $flag->update([
            'status'      => $data['status'],
            'review_note' => $data['note'] ?? null,
            'reviewed_by' => $isOpen ? null : $request->user()->id,
            'reviewed_at' => $isOpen ? null : now(),
        ]);
        AuditTrail::describe("Flag on prescription {$flag->prescription?->prescription_number} set to {$data['status']}", $flag->prescription);

        return back()->with('success', 'Flag updated.');
    }
}
