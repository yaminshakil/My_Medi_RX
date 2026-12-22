<?php

namespace App\Observers;

use App\Models\Prescription;
use App\Services\Admin\AuditTrail;

/** Keeps the history of every prescription, without what is written in it. */
class PrescriptionObserver
{
    public function created(Prescription $prescription): void
    {
        $this->record($prescription, 'Prescription written', ['status' => $prescription->status ?? 'issued']);
    }

    public function updated(Prescription $prescription): void
    {
        $changed = array_values(array_diff(array_keys($prescription->getChanges()), ['updated_at']));

        if ($changed !== []) {
            $this->record($prescription, 'Prescription changed', ['fields' => $changed, 'status' => $prescription->status]);
        }
    }

    public function deleted(Prescription $prescription): void
    {
        $this->record($prescription, 'Prescription deleted', [], 'warning');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(Prescription $prescription, string $action, array $details, string $level = 'info'): void
    {
        AuditTrail::record('prescription', $action, "{$action}: {$prescription->prescription_number}", rescue(fn () => request()->user(), null, false), $prescription, $details, $level);
    }
}
