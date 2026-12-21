<?php

namespace App\Console\Commands;

use App\Models\MedicationSchedule;
use App\Services\Patients\MedicationLogGenerator;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class GenerateMedicationDoses extends Command
{
    protected $signature = 'medications:generate-doses';

    protected $description = 'Create the coming week of doses for every active medication schedule';

    public function handle(MedicationLogGenerator $doses): int
    {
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
