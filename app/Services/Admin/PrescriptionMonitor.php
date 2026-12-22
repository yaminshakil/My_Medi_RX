<?php

namespace App\Services\Admin;

use App\Models\Prescription;
use App\Models\PrescriptionFlag;
use App\Models\PrescriptionMedicine;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Looks through recent prescriptions for patterns that can mean a mistake or
 * misuse, and marks them for a person to check.
 */
class PrescriptionMonitor
{
    private const SCAN_KEY = 'prescription-monitor-scan';

    /** Checks at most every ten minutes, so opening the page often costs nothing. */
    public function scanIfStale(): void
    {
        if (Cache::add(self::SCAN_KEY, true, 600)) {
            rescue(fn () => $this->scan());
        }
    }

    /**
     * A flag that somebody has already reviewed is left as it is.
     *
     * @return int How many new flags were made.
     */
    public function scan(): int
    {
        $since = today()->subDays(config('prescription-monitor.scan_days'));
        $found = 0;

        Prescription::query()
            ->whereIn('status', ['issued', 'completed'])
            ->where('created_at', '>=', $since)
            ->with(['medications.medicine:id,brand_name,generic_name', 'doctor' => fn ($query) => $query->select('id', 'name')->without('profileImage')->with('doctor')])
            ->chunkById(200, function (Collection $prescriptions) use (&$found): void {
                foreach ($prescriptions as $prescription) {
                    foreach ($this->concerns($prescription) as [$rule, $severity, $reason]) {
                        $flag = PrescriptionFlag::query()->firstOrCreate(
                            ['prescription_id' => $prescription->id, 'rule' => $rule],
                            ['severity' => $severity, 'reason' => $reason],
                        );
                        $found += $flag->wasRecentlyCreated ? 1 : 0;
                    }
                }
            });

        return $found + $this->flagBusyDays($since);
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function concerns(Prescription $prescription): array
    {
        $concerns = [];
        $medicines = $prescription->medications;
        $controlled = $medicines->filter(fn (PrescriptionMedicine $item): bool => $this->controlledName($item) !== null);

        if ($controlled->isNotEmpty()) {
            $names = $controlled->map(fn (PrescriptionMedicine $item): string => ucfirst((string) $this->controlledName($item)))->unique();
            $concerns[] = ['controlled_medicine', 'medium', 'Contains a medicine that is often misused: '.$names->implode(', ').'.'];

            foreach ($names as $name) {
                if ($this->otherDoctorGaveIt($prescription, strtolower($name))) {
                    $concerns[] = ['repeat_controlled', 'high', "The patient got {$name} from more than one doctor within ".config('prescription-monitor.repeat_days').' days.'];

                    break;
                }
            }
        }

        if ($medicines->count() > config('prescription-monitor.medicine_limit')) {
            $concerns[] = ['many_medicines', 'low', "{$medicines->count()} medicines on one prescription."];
        }

        $repeated = $medicines->countBy('medicine_id')->filter(fn (int $count): bool => $count > 1);

        if ($repeated->isNotEmpty()) {
            $medicine = $medicines->firstWhere('medicine_id', $repeated->keys()->first())?->medicine;
            $concerns[] = ['duplicate_medicine', 'low', 'The same medicine is written twice: '.($medicine?->brand_name ?? 'unknown').'.'];
        }

        if ($prescription->doctor?->doctor !== null && ! $prescription->doctor->doctor->isApproved()) {
            $concerns[] = ['unverified_doctor', 'high', 'The doctor\'s account is not approved.'];
        }

        return $concerns;
    }

    private function controlledName(PrescriptionMedicine $item): ?string
    {
        $generic = strtolower((string) $item->medicine?->generic_name);

        foreach (config('prescription-monitor.controlled') as $name) {
            if (str_contains($generic, $name)) {
                return $name;
            }
        }

        return null;
    }

    private function otherDoctorGaveIt(Prescription $prescription, string $name): bool
    {
        $days = config('prescription-monitor.repeat_days');

        return Prescription::query()
            ->whereKeyNot($prescription->id)
            ->where('patient_id', $prescription->patient_id)
            ->where('doctor_id', '!=', $prescription->doctor_id)
            ->whereIn('status', ['issued', 'completed'])
            ->whereBetween('created_at', [$prescription->created_at->copy()->subDays($days), $prescription->created_at])
            ->whereHas('medications.medicine', fn ($query) => $query->where('generic_name', 'like', "%{$name}%"))
            ->exists();
    }

    /** The prescription that went over the daily number carries the flag for that day. */
    private function flagBusyDays(CarbonInterface $since): int
    {
        $limit = config('prescription-monitor.daily_limit');
        $found = 0;

        $busy = Prescription::query()->toBase()
            ->whereNull('deleted_at')
            ->where('created_at', '>=', $since)
            ->whereNotNull('doctor_id')
            ->selectRaw('doctor_id, DATE(created_at) as day, COUNT(*) as total, MAX(id) as last_id')
            ->groupByRaw('doctor_id, DATE(created_at)')
            ->having('total', '>', $limit)
            ->get();

        foreach ($busy as $day) {
            $alreadyFlagged = PrescriptionFlag::query()->where('rule', 'busy_day')
                ->whereHas('prescription', fn ($query) => $query->where('doctor_id', $day->doctor_id)->whereDate('created_at', $day->day))
                ->exists();

            if (! $alreadyFlagged) {
                PrescriptionFlag::query()->create(['prescription_id' => $day->last_id, 'rule' => 'busy_day', 'severity' => 'medium', 'reason' => "This doctor wrote {$day->total} prescriptions on {$day->day}."]);
                $found++;
            }
        }

        return $found;
    }
}
