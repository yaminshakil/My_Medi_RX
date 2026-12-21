<?php

namespace Database\Seeders;

use App\Models\VaccinationSchedule;
use App\Models\Vaccine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Bangladesh EPI timetable for children under two and women aged 15 to 49, as
 * published by the Directorate General of Health Services (28 April 2025), plus
 * the typhoid and HPV vaccines added to the programme, and two optional adult
 * vaccines. Ages are in days and use the longest possible months, so a dose is
 * never planned before the stated age. Vaccines or doses that an admin has
 * changed are left as they are. Safe to run more than once.
 */
class NationalVaccinationScheduleSeeder extends Seeder
{
    /**
     * code => [name, protects against, audience, doses as [age in days, days since the previous dose]]
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: list<array{0: int|null, 1: int|null}>}>
     */
    private const VACCINES = [
        'BCG'   => ['BCG', 'Tuberculosis', 'child', [[0, null]]],
        'OPV0'  => ['OPV birth dose', 'Polio. Given within 14 days of birth.', 'child', [[0, null]]],
        'PENTA' => ['Pentavalent', 'Diphtheria, whooping cough, tetanus, hepatitis B and Hib', 'child', [[42, null], [70, 28], [98, 28]]],
        'OPV'   => ['OPV', 'Polio', 'child', [[42, null], [70, 28], [98, 28]]],
        'PCV'   => ['PCV', 'Pneumonia', 'child', [[42, null], [70, 28], [98, 28]]],
        'IPV'   => ['IPV', 'Polio', 'child', [[42, null], [98, 56]]],
        'MR'    => ['MR', 'Measles and rubella', 'child', [[276, null], [458, 28]]],
        'TCV'   => ['Typhoid (TCV)', 'Typhoid', 'child', [[458, null]]],
        'HPV'   => ['HPV', 'Cervical cancer. One dose for girls from age 10.', 'girl', [[3653, null]]],
        'TD'    => ['Td', 'Tetanus and diphtheria', 'woman', [[5479, null], [null, 28], [null, 183], [null, 365], [null, 365]]],
        'HEPB'  => ['Hepatitis B (adult)', 'Hepatitis B. For adults not vaccinated before; ask a doctor.', 'adult', [[null, null], [null, 30], [null, 150]]],
        'FLU'   => ['Influenza', 'Seasonal flu. Once a year; ask a doctor.', 'adult', [[null, null]]],
    ];

    public function run(): void
    {
        foreach (self::VACCINES as $code => [$name, $description, $audience, $doses]) {
            $vaccine = Vaccine::withTrashed()->where('code', $code)->first();

            if ($vaccine?->trashed()) {
                continue;
            }

            // The uuid is set here because model events are off while seeding.
            $vaccine ??= Vaccine::forceCreate([
                'uuid'        => (string) Str::uuid(),
                'code'        => $code,
                'name'        => $name,
                'description' => $description,
                'is_active'   => true,
            ]);

            foreach ($doses as $index => [$age, $interval]) {
                VaccinationSchedule::query()->firstOrCreate(
                    [
                        'vaccine_id'    => $vaccine->id,
                        'schedule_name' => 'National schedule',
                        'dose_number'   => $index + 1,
                    ],
                    [
                        'audience'             => $audience,
                        'recommended_age_days' => $age,
                        'interval_days'        => $interval,
                        'is_active'            => true,
                    ],
                );
            }
        }
    }
}
