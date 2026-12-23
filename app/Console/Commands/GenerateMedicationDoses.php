<?php

namespace App\Console\Commands;

use App\Models\MedicationSchedule;
use App\Models\PatientMedication;
use App\Services\Patients\MedicationLogGenerator;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class GenerateMedicationDoses extends Command
{
    protected $signature = 'medications:generate-doses';

    protected $description = 'Close finished medicines and create the coming week of doses for the others';

    public function handle(MedicationLogGenerator $doses): int
    {
        // A finished medicine leaves the current list and no longer asks for a refill.
        PatientMedication::query()
            ->where('status', 'active')
            ->whereDate('end_date', '<', today())
            ->update(['status' => 'completed']);

        MedicationSchedule::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->whereHas('medication', fn (Builder $query) => $query->where('status', 'active'))
            ->with('medication')
            ->chunkById(200, function ($schedules) use ($doses): void {
                foreach ($schedules as $schedule) {
                    $doses->generateUpcoming($schedule);
                }
            });

        return self::SUCCESS;
    }
}
