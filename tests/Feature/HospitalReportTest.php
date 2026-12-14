<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HospitalReportTest extends TestCase
{
    use RefreshDatabase;

    private const JUNE = ['from' => '2026-06-01', 'to' => '2026-06-30'];

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/hospital-reports')->assertRedirect('/login');
    }

    public function test_returns_403_for_a_signed_in_patient(): void
    {
        $this->actingAs($this->userWithRole('Patient'))
            ->get('/admin/hospital-reports')
            ->assertForbidden();
    }

    public function test_hospital_account_sees_appointment_outcomes_and_patient_counts_for_its_hospital(): void
    {
        $owner = $this->userWithRole('Hospital');
        $chamber = DoctorChamber::factory()->for(Hospital::factory()->ownedBy($owner))->create();
        $returning = Patient::factory()->create();
        $newcomer = Patient::factory()->create();

        $this->appointment($chamber, '2026-05-20', 'completed', $returning);
        $this->appointment($chamber, '2026-06-03', 'completed', $returning);
        $this->appointment($chamber, '2026-06-10', 'completed', $newcomer);
        $this->appointment($chamber, '2026-06-11', 'completed', $newcomer);
        $this->appointment($chamber, '2026-06-12', 'cancelled');
        $this->appointment($chamber, '2026-06-13', 'absent');
        $this->appointment($chamber, '2026-06-30', 'confirmed');
        $this->appointment(DoctorChamber::factory()->create(), '2026-06-10', 'completed');

        $this->actingAs($owner)
            ->get('/admin/hospital-reports?'.http_build_query(self::JUNE))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Hospitals/Reports/Index')
                ->where('report.hospital.id', $chamber->hospital_id)
                ->where('report.summary.appointments', 6)
                ->where('report.summary.completed', 3)
                ->where('report.summary.cancelled', 1)
                ->where('report.summary.absent', 1)
                ->where('report.summary.upcoming', 1)
                ->where('report.summary.fulfilment_rate', 60)
                ->where('report.summary.unique_patients', 2)
                ->where('report.summary.new_patients', 1)
                ->where('hospitals', [])
            );
    }

    public function test_hospital_account_gets_404_for_another_hospital(): void
    {
        $owner = $this->userWithRole('Hospital');
        Hospital::factory()->ownedBy($owner)->create();
        $otherHospital = Hospital::factory()->create();

        $this->actingAs($owner)
            ->get('/admin/hospital-reports?hospital_id='.$otherHospital->id)
            ->assertNotFound();

        $this->actingAs($owner)
            ->get('/admin/hospital-reports/export/csv?hospital_id='.$otherHospital->id)
            ->assertNotFound();
    }

    public function test_hospital_account_without_a_hospital_gets_an_empty_report(): void
    {
        $this->actingAs($this->userWithRole('Hospital'))
            ->get('/admin/hospital-reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('report', null));
    }

    public function test_admin_can_report_on_any_hospital(): void
    {
        $chamber = DoctorChamber::factory()->create();
        $this->appointment($chamber, '2026-06-05', 'completed');

        $this->actingAs($this->userWithRole('Admin'))
            ->get('/admin/hospital-reports?'.http_build_query([...self::JUNE, 'hospital_id' => $chamber->hospital_id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.hospital.id', $chamber->hospital_id)
                ->where('report.summary.completed', 1)
                ->has('hospitals', 1)
            );
    }

    public function test_monthly_trend_lists_every_month_in_the_range_including_empty_ones(): void
    {
        $owner = $this->userWithRole('Hospital');
        $chamber = DoctorChamber::factory()->for(Hospital::factory()->ownedBy($owner))->create();
        $this->appointment($chamber, '2026-01-15', 'completed');
        $this->appointment($chamber, '2026-03-02', 'completed');
        $this->appointment($chamber, '2026-03-20', 'cancelled');

        $this->actingAs($owner)
            ->get('/admin/hospital-reports?from=2026-01-01&to=2026-03-31&group_by=month')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.trend.0.period', '2026-01')
                ->where('report.trend.0.completed', 1)
                ->where('report.trend.1.period', '2026-02')
                ->where('report.trend.1.appointments', 0)
                ->where('report.trend.2.period', '2026-03')
                ->where('report.trend.2.appointments', 2)
                ->where('report.trend.2.fulfilment_rate', 50)
            );
    }

    public function test_long_ranges_are_grouped_by_month_unless_day_is_chosen(): void
    {
        $owner = $this->userWithRole('Hospital');
        Hospital::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->get('/admin/hospital-reports?from=2026-01-01&to=2026-06-30')
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.group_by', 'month')
                ->has('report.trend', 6)
            );

        $this->actingAs($owner)
            ->get('/admin/hospital-reports?'.http_build_query(self::JUNE))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.group_by', 'day')
                ->has('report.trend', 30)
            );
    }

    public function test_doctor_workload_counts_consultations_patients_and_prescriptions_per_doctor(): void
    {
        $owner = $this->userWithRole('Hospital');
        $hospital = Hospital::factory()->ownedBy($owner)->create();
        $busy = DoctorChamber::factory()->for($hospital)->create();
        $idle = DoctorChamber::factory()->for($hospital)->create();
        $patient = Patient::factory()->create();

        $this->appointment($busy, '2026-06-02', 'completed', $patient);
        $this->appointment($busy, '2026-06-09', 'completed', $patient);
        $this->appointment($busy, '2026-06-16', 'absent');
        Prescription::factory()->create(['chamber_id' => $busy->id, 'created_at' => '2026-06-02 10:00:00']);
        Prescription::factory()->create(['chamber_id' => $busy->id, 'created_at' => '2026-05-02 10:00:00']);

        $this->actingAs($owner)
            ->get('/admin/hospital-reports?'.http_build_query(self::JUNE))
            ->assertInertia(fn (Assert $page) => $page
                ->has('report.doctors', 2)
                ->where('report.doctors.0.doctor_id', $busy->doctor_id)
                ->where('report.doctors.0.appointments', 3)
                ->where('report.doctors.0.completed', 2)
                ->where('report.doctors.0.unique_patients', 1)
                ->where('report.doctors.0.prescriptions', 1)
                ->where('report.doctors.0.fulfilment_rate', 66.7)
                ->where('report.doctors.1.doctor_id', $idle->doctor_id)
                ->where('report.doctors.1.appointments', 0)
                ->where('report.doctors.1.fulfilment_rate', null)
            );
    }

    public function test_department_gets_visits_from_the_roster_first_and_the_home_department_otherwise(): void
    {
        $owner = $this->userWithRole('Hospital');
        $hospital = Hospital::factory()->ownedBy($owner)->create();
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        $cardiology = Department::factory()->for($hospital)->create(['name' => 'Cardiology', 'sort_order' => 1]);
        $pediatrics = Department::factory()->for($hospital)->create(['name' => 'Pediatrics', 'sort_order' => 2]);
        $cardiology->doctors()->attach($chamber->doctor_id);

        DB::table('doctor_rosters')->insert([
            'hospital_id'   => $hospital->id,
            'department_id' => $pediatrics->id,
            'doctor_id'     => $chamber->doctor_id,
            'roster_date'   => '2026-06-10',
            'start_time'    => '09:00:00',
            'end_time'      => '13:00:00',
            'status'        => 'scheduled',
        ]);

        $this->appointment($chamber, '2026-06-09', 'completed');
        $this->appointment($chamber, '2026-06-10', 'completed');
        $this->appointment($chamber, '2026-06-10', 'completed');
        $this->appointment($this->unassignedDoctorChamber($hospital), '2026-06-11', 'completed');

        $this->actingAs($owner)
            ->get('/admin/hospital-reports?'.http_build_query(self::JUNE))
            ->assertInertia(fn (Assert $page) => $page
                ->has('report.departments', 3)
                ->where('report.departments.0.name', 'Cardiology')
                ->where('report.departments.0.completed', 1)
                ->where('report.departments.0.share_of_visits', 25)
                ->where('report.departments.0.rostered_shifts', 0)
                ->where('report.departments.1.name', 'Pediatrics')
                ->where('report.departments.1.completed', 2)
                ->where('report.departments.1.rostered_shifts', 1)
                ->where('report.departments.1.rostered_hours', 4)
                ->where('report.departments.1.visits_per_shift', 2)
                ->where('report.departments.2.name', 'Unassigned')
                ->where('report.departments.2.completed', 1)
            );
    }

    public function test_rejects_an_end_date_before_the_start_date(): void
    {
        $owner = $this->userWithRole('Hospital');

        $this->actingAs($owner)
            ->from('/admin/hospital-reports')
            ->get('/admin/hospital-reports?from=2026-06-10&to=2026-06-01')
            ->assertRedirect('/admin/hospital-reports')
            ->assertSessionHasErrors(['to' => 'The end date must be on or after the start date.']);
    }

    public function test_rejects_a_range_longer_than_366_days(): void
    {
        $owner = $this->userWithRole('Hospital');

        $this->actingAs($owner)
            ->from('/admin/hospital-reports')
            ->get('/admin/hospital-reports?from=2025-01-01&to=2026-06-30')
            ->assertRedirect('/admin/hospital-reports')
            ->assertSessionHasErrors(['from' => 'Choose a date range of 366 days or less.']);
    }

    public function test_csv_export_contains_the_report_and_neutralises_spreadsheet_formulas(): void
    {
        $owner = $this->userWithRole('Hospital');
        $hospital = Hospital::factory()->ownedBy($owner)->create(['hospital_name' => '=HYPERLINK("http://evil.test")']);
        $chamber = DoctorChamber::factory()->for($hospital)->create();
        $this->appointment($chamber, '2026-06-05', 'completed');

        $response = $this->actingAs($owner)
            ->get('/admin/hospital-reports/export/csv?'.http_build_query(self::JUNE));

        $response->assertOk()
            ->assertDownload("hospital-{$hospital->id}-report-2026-06-01-to-2026-06-30.csv");

        $rows = array_map(
            fn (string $line): array => str_getcsv($line, ',', '"', ''),
            explode("\n", trim($response->streamedContent()))
        );

        $this->assertSame(['Hospital report', "'=HYPERLINK(\"http://evil.test\")"], $rows[0]);
        $this->assertContains(['Completed visits', '1'], $rows);
        $this->assertContains(['Fulfilment rate', '100%'], $rows);
        $this->assertContains(['2026-06-05', '1', '1', '1', '0', '0', '100%'], $rows);
    }

    public function test_pdf_export_downloads_a_pdf(): void
    {
        $owner = $this->userWithRole('Hospital');
        $hospital = Hospital::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->get('/admin/hospital-reports/export/pdf?'.http_build_query(self::JUNE))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload("hospital-{$hospital->id}-report-2026-06-01-to-2026-06-30.pdf");
    }

    public function test_unknown_export_format_returns_404(): void
    {
        $owner = $this->userWithRole('Hospital');
        Hospital::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->get('/admin/hospital-reports/export/xlsx')
            ->assertNotFound();
    }

    private function appointment(DoctorChamber $chamber, string $date, string $status, ?Patient $patient = null): Appointment
    {
        return Appointment::factory()
            ->for($chamber, 'chamber')
            ->for($patient ?? Patient::factory(), 'patient')
            ->create(['appointment_date' => $date, 'status' => $status]);
    }

    private function unassignedDoctorChamber(Hospital $hospital): DoctorChamber
    {
        return DoctorChamber::factory()->for($hospital)->create();
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create(['first_name' => $roleName, 'last_name' => 'User']);
        $user->roles()->attach(Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']));

        return $user;
    }
}
