<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            AdminMenuSeeder::class,
            SubscriptionPlanMenuSeeder::class,
            PharmacyMenuSeeder::class,
            HospitalReportMenuSeeder::class,
            OpdQueueMenuSeeder::class,
            PatientRecordsMenuSeeder::class,
            HospitalStaffingSeeder::class,
            RoleNavigationMenuSeeder::class,
            AdminPanelSeeder::class,
            MenuBanglaSeeder::class,
            CountriesTableSeeder::class,
            SettingSeeder::class,
            MedicalSpecialtiesSeeder::class,
            HospitalTypeSeeder::class,
            StaticTranslationsSeeder::class,
            NationalVaccinationScheduleSeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}
