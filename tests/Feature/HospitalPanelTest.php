<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorAttendance;
use App\Models\DoctorChamber;
use App\Models\DoctorLeave;
use App\Models\Hospital;
use App\Models\HospitalType;
use App\Models\HospitalVerificationDocument;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\QueueToken;
use App\Models\User;
use App\Modules\BloodBank\Models\BloodBag;
use App\Modules\BloodBank\Models\BloodIssue;
use App\Modules\BloodBank\Models\EmergencyRequest;
use App\Modules\BloodBank\Models\Physician;
use App\Modules\BloodBank\Models\StorageUnit;
use App\Modules\BloodBank\Notifications\NearExpiryNotification;
use App\Notifications\AddedToHospital;
use App\Notifications\HospitalReviewed;
use App\Notifications\HospitalSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HospitalPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private Hospital $hospital;

    private Hospital $otherHospital;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Admin', 'Hospital', 'Doctor', 'Patient'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        Notification::fake();
        $this->travelTo('2026-12-21 10:00:00'); // A Monday.

        $this->admin = $this->userWithRole('Admin');
        $this->owner = $this->userWithRole('Hospital');
        $this->hospital = Hospital::factory()->ownedBy($this->owner)->create();
        $this->otherHospital = Hospital::factory()->ownedBy($this->userWithRole('Hospital'))->create();
    }

    public function test_a_new_hospital_registers_uploads_documents_and_is_approved_by_an_administrator(): void
    {
        Storage::fake('local');
        $owner = $this->userWithRole('Hospital');
        $type = HospitalType::query()->create(['name' => 'General', 'slug' => 'general', 'status' => true, 'sort_order' => 1]);
        $details = ['hospital_name' => 'New Care', 'hospital_type_id' => $type->id, 'mobile_number' => '01711111111', 'address' => 'Mirpur', 'hospital_email' => 'care@example.test'];

        $this->actingAs($owner)->get('/admin/patient-records')->assertRedirect(route('hospital.create'));
        $this->actingAs($owner)->post('/admin/hospitals/create', $details)->assertSessionHasErrors(['latitude', 'longitude']);
        $this->actingAs($owner)->post('/admin/hospitals/create', [...$details, 'latitude' => 23.8, 'longitude' => 90.4, 'status' => 1, 'verification_status' => 'approved']);

        $owner = $owner->fresh();
        $hospital = $owner->hospital;
        $this->assertSame('pending', $hospital->verification_status);
        $this->assertSame('care@example.test', $hospital->email);
        $this->actingAs($owner->fresh())->get('/admin/hospitals/create')->assertRedirect(route('hospital.verification', $hospital->uuid));

        foreach (['/admin/patient-records', '/admin/departments', '/admin/hospital-appointments', '/admin/hospital-doctors', '/admin/opd-queue'] as $page) {
            $this->actingAs($owner)->get($page)->assertRedirect(route('hospital.verification', $hospital->uuid));
        }
        $this->actingAs($owner)->get(route('blood-bank.dashboard'))->assertRedirect(route('hospital.verification', $hospital->uuid));

        foreach (['medical_license', 'health_authority_approval'] as $documentType) {
            $this->actingAs($owner)->post(route('hospital.verification.documents.store', $hospital->uuid), [
                'document_type' => $documentType,
                'document'      => UploadedFile::fake()->create('licence.pdf', 20, 'application/pdf'),
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame('under_review', $hospital->fresh()->verification_status);
        Notification::assertSentTo($this->admin, HospitalSubmitted::class);

        $this->actingAs($this->admin)->post(route('hospital.verification.approve', $hospital->uuid))->assertSessionHasErrors('verification');

        foreach ($hospital->verificationDocuments as $document) {
            $this->actingAs($this->admin)->post(route('hospital.verification.documents.approve', $document))->assertRedirect();
        }
        $this->actingAs($this->admin)->post(route('hospital.verification.approve', $hospital->uuid))->assertSessionHasNoErrors();

        $this->assertTrue($hospital->fresh()->isApproved());
        Notification::assertSentTo($owner, HospitalReviewed::class);
        $this->actingAs($owner->fresh())->get('/admin/patient-records')->assertOk();
    }

    public function test_only_administrators_decide_and_only_the_owner_sees_the_documents(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('hospital-verification/licence.pdf', 'private');
        $this->hospital->update(['verification_status' => 'under_review', 'status' => 0]);
        $document = $this->hospital->verificationDocuments()->create([
            'document_type' => 'medical_license', 'document_path' => 'hospital-verification/licence.pdf', 'verification_status' => 'pending',
        ]);
        $stranger = $this->otherHospital->owner;

        $this->actingAs($this->owner)->post(route('hospital.verification.approve', $this->hospital->uuid))->assertForbidden();
        $this->actingAs($this->owner)->post(route('hospital.verification.documents.approve', $document))->assertForbidden();
        $this->actingAs($this->owner)->get(route('hospital.verification.documents.file', $document))->assertOk();

        $this->actingAs($stranger)->get(route('hospital.verification', $this->hospital->uuid))->assertNotFound();
        $this->actingAs($stranger)->get(route('hospital.verification.documents.file', $document))->assertNotFound();
        $this->actingAs($stranger)->delete(route('hospital.verification.documents.destroy', $document))->assertNotFound();
        $this->actingAs($this->userWithRole('Patient'))->get(route('hospital.verification.documents.file', $document))->assertForbidden();

        $this->assertSame('pending', $document->fresh()->verification_status);
        $this->assertSame('under_review', $this->hospital->fresh()->verification_status);
    }

    public function test_a_renewed_document_does_not_close_an_approved_hospital(): void
    {
        $document = $this->hospital->verificationDocuments()->create([
            'document_type' => 'medical_license', 'document_path' => 'x.pdf', 'verification_status' => 'pending',
        ]);

        $this->actingAs($this->admin)->post(route('hospital.verification.documents.reject', $document), ['rejection_reason' => 'Blurred']);
        $this->assertTrue($this->hospital->fresh()->isApproved());

        $this->actingAs($this->admin)->post(route('hospital.verification.documents.approve', $document));
        $this->assertTrue($this->hospital->fresh()->isApproved());
        $this->assertSame(1, HospitalVerificationDocument::query()->count());
    }

    public function test_a_hospital_with_doctors_opens_its_edit_page_and_the_app_sees_no_private_details(): void
    {
        $doctor = $this->userWithRole('Doctor');
        Doctor::query()->create(['user_id' => $doctor->id, 'registration_no' => 'A-54321', 'phone' => '01712345678', 'designation' => 'Consultant']);
        DoctorChamber::factory()->for($this->hospital)->create(['doctor_id' => $doctor->id]);

        $this->actingAs($this->owner)->get(route('hospital.edit', $this->hospital->uuid))->assertOk();

        $this->actingAs($this->owner, 'api')->getJson("/api/v1/hospitals/{$this->hospital->uuid}")
            ->assertOk()
            ->assertJsonPath('data.0.doctors.0.name', $doctor->name)
            ->assertJsonPath('data.0.doctors.0.doctor.designation', 'Consultant')
            ->assertDontSee('01712345678')
            ->assertDontSee($doctor->email);
    }

    public function test_a_hospital_cannot_change_or_delete_another_hospital(): void
    {
        $this->actingAs($this->owner)->get(route('hospital.edit', $this->otherHospital->uuid))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('hospital.delete', $this->otherHospital->id))->assertNotFound();
        $this->assertNotSoftDeleted($this->otherHospital);

        $type = HospitalType::query()->create(['name' => 'General', 'slug' => 'general', 'status' => true, 'sort_order' => 1]);
        $details = ['hospital_name' => 'Renamed', 'hospital_type_id' => $type->id, 'mobile_number' => '01711111111', 'address' => 'Mirpur', 'latitude' => 23.8, 'longitude' => 90.4];

        $this->actingAs($this->owner)->post(route('hospital.update', $this->otherHospital->id), $details)->assertNotFound();
        $this->actingAs($this->owner)->post(route('hospital.update', $this->hospital->id), $details)->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $this->hospital->fresh()->hospital_name);

        Role::firstOrCreate(['name' => 'Hospital', 'guard_name' => 'api'])->users()->attach($this->owner);
        $this->actingAs($this->owner->fresh(), 'api')->putJson("/api/v1/hospitals/{$this->otherHospital->uuid}", $details)->assertNotFound();
        $this->actingAs($this->owner->fresh(), 'api')->putJson("/api/v1/hospitals/{$this->hospital->uuid}", $details)->assertOk();
    }

    public function test_blood_bank_records_stay_inside_one_hospital(): void
    {
        [$myBag, $myPhysician] = $this->bloodStock($this->hospital, 'MINE');
        [$theirBag, $theirPhysician] = $this->bloodStock($this->otherHospital, 'THEIRS');
        $theirRequest = $this->emergency($this->otherHospital);
        $patient = Patient::factory()->create(['blood_group' => 'O+']);
        $stranger = Patient::factory()->create(['blood_group' => 'O+', 'name' => 'Unknown Person']);
        Appointment::factory()->create(['patient_id' => $patient->id, 'chamber_id' => $this->chamber($this->hospital)->id]);

        $this->actingAs($this->owner)->get(route('blood-bank.bags.index'))
            ->assertInertia(fn (Assert $page) => $page->has('bags.data', 1)->where('bags.data.0.bag_number', 'MINE')->has('options.storage_units', 1));
        $this->actingAs($this->owner)->get(route('blood-bank.dashboard'))->assertInertia(fn (Assert $page) => $page->where('summary.available_units', 1));
        $this->actingAs($this->admin)->get(route('blood-bank.bags.index'))->assertInertia(fn (Assert $page) => $page->has('bags.data', 2));

        $this->actingAs($this->owner)->patch(route('blood-bank.bags.discard', $theirBag), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->owner)->get(route('blood-bank.emergency.show', $theirRequest))->assertNotFound();
        $this->actingAs($this->owner)->put(route('blood-bank.storage-units.update', $theirBag->storage_unit_id), [])->assertNotFound();
        $this->actingAs($this->owner)->get(route('blood-bank.issues.create', ['patient_search' => 'Unknown', 'patient_id' => $stranger->id]))
            ->assertInertia(fn (Assert $page) => $page->has('patients', 0)->where('patient', null));

        $issue = ['blood_bag_id' => $theirBag->id, 'patient_id' => $stranger->id, 'physician_id' => $theirPhysician->id, 'emergency_request_id' => $theirRequest->id, 'indication' => 'Anaemia'];
        $this->actingAs($this->owner)->post(route('blood-bank.issues.store'), $issue)
            ->assertSessionHasErrors(['blood_bag_id', 'patient_id', 'physician_id', 'emergency_request_id']);

        $this->actingAs($this->owner)
            ->post(route('blood-bank.issues.store'), ['blood_bag_id' => $myBag->id, 'patient_id' => $patient->id, 'physician_id' => $myPhysician->id, 'indication' => 'Anaemia'])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->hospital->id, BloodIssue::query()->withoutGlobalScopes()->sole()->hospital_id);

        $this->actingAs($this->owner)->get(route('hospital.records.show', $patient))
            ->assertInertia(fn (Assert $page) => $page->has('transfusions', 1)->where('transfusions.0.physician', $myPhysician->name));
    }

    public function test_each_hospital_is_warned_about_its_own_expiring_blood_only(): void
    {
        $this->bloodStock($this->hospital, 'MINE', now()->addDay());
        $this->bloodStock($this->otherHospital, 'THEIRS', now()->addYear());

        $this->artisan('blood-bank:check-expiry')->assertSuccessful();

        Notification::assertSentTo($this->owner, NearExpiryNotification::class, fn (NearExpiryNotification $notice): bool => count($notice->lines) === 1);
        Notification::assertNotSentTo($this->otherHospital->owner, NearExpiryNotification::class);
    }

    public function test_the_hospitals_doctors_can_be_chosen_as_attending_physicians(): void
    {
        $doctor = $this->chamber($this->hospital)->doctor;

        $this->actingAs($this->owner)->get(route('blood-bank.issues.create'))
            ->assertInertia(fn (Assert $page) => $page->has('physicians', 1)->where('physicians.0.label', $doctor->name));
        $this->actingAs($this->owner)->get(route('blood-bank.physicians.index'))->assertOk();

        $this->assertSame(1, Physician::query()->withoutGlobalScopes()->count());
    }

    public function test_a_hospital_adds_a_new_doctor_and_invites_them(): void
    {
        $department = Department::factory()->for($this->hospital)->create();
        $details = $this->doctorDetails(['department_id' => $department->id, 'room_number' => '204', 'extension_number' => '1204']);

        $this->actingAs($this->owner)->post(route('hospital.doctors.store'), $details)->assertRedirect()->assertSessionHasNoErrors();

        $doctor = User::query()->where('email', 'new.doctor@example.test')->sole();
        $this->assertTrue($doctor->hasRole('Doctor'));
        $this->assertSame('A-54321', $doctor->doctor->registration_no);
        $this->assertSame('204', $doctor->departments->sole()->pivot->room_number);
        Notification::assertSentTo($doctor, AddedToHospital::class);

        $this->actingAs($this->owner)->get(route('hospital.doctors.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('doctors.data', 1)
                ->where('doctors.data.0.registration_no', 'A-54321')
                ->where('doctors.data.0.state', 'on_duty')
                ->where('doctors.data.0.invited', true));

        $this->actingAs($this->owner)->post(route('hospital.doctors.store'), $details)->assertSessionHasErrors('registration_no');

        auth()->logout();
        $this->post(route('password.store'), [
            'token' => Password::broker()->createToken($doctor), 'email' => $doctor->email, 'password' => 'Medi-Rx-2026!', 'password_confirmation' => 'Medi-Rx-2026!',
        ])->assertRedirect(route('login'));
        $this->assertNotNull($doctor->fresh()->email_verified_at);
    }

    public function test_a_doctor_with_an_account_is_linked_and_keeps_their_own_details(): void
    {
        $doctor = $this->userWithRole('Doctor');
        Doctor::query()->create(['user_id' => $doctor->id, 'registration_no' => 'A-54321', 'qualification' => 'MBBS', 'active' => true]);

        $this->actingAs($this->owner)->getJson(route('hospital.doctors.lookup', ['registration_no' => 'a54321']))
            ->assertOk()->assertJsonPath('doctor.name', $doctor->name)->assertJsonMissing(['email' => $doctor->email]);

        $this->actingAs($this->owner)->post(route('hospital.doctors.store'), $this->doctorDetails())->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('hospital.doctors.update', $doctor->id), $this->doctorDetails(['name' => 'Changed', 'fee' => 900]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($doctor->name, $doctor->fresh()->name);
        $this->assertSame('MBBS', $doctor->doctor->fresh()->qualification);
        $this->assertEquals(900, $this->hospital->chambers()->sole()->fee);
        $this->actingAs($this->otherHospital->owner)->put(route('hospital.doctors.update', $doctor->id), $this->doctorDetails())->assertNotFound();
    }

    public function test_a_doctor_leaves_only_after_upcoming_appointments_and_history_stays(): void
    {
        $chamber = $this->chamber($this->hospital);
        $appointment = Appointment::factory()->confirmed()->create(['chamber_id' => $chamber->id, 'appointment_date' => '2026-12-28']);

        $this->actingAs($this->owner)->delete(route('hospital.doctors.destroy', $chamber->doctor_id))->assertSessionHasErrors('doctor');

        $appointment->update(['status' => 'cancelled']);
        $this->actingAs($this->owner)->delete(route('hospital.doctors.destroy', $chamber->doctor_id))->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get(route('hospital.doctors.index'))->assertInertia(fn (Assert $page) => $page->has('doctors.data', 0));
        $this->actingAs($this->owner)->get(route('hospital.records.show', $appointment->patient))->assertOk();
        $this->actingAs($this->owner)->post(route('hospital.appointments.store'), $this->booking($chamber, $appointment->patient))->assertSessionHasErrors('appointment_date');
    }

    public function test_an_appointment_is_booked_only_in_a_free_time_of_the_doctor(): void
    {
        $chamber = $this->chamber($this->hospital);
        [$first, $second] = Patient::factory()->count(2)->create()->all();

        $this->actingAs($this->owner)->post(route('hospital.appointments.store'), $this->booking($chamber, $first))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['patient_id' => $first->id, 'chamber_id' => $chamber->id, 'status' => 'confirmed']);

        $book = fn (array $changes) => $this->actingAs($this->owner)->post(route('hospital.appointments.store'), [...$this->booking($chamber, $second), ...$changes]);
        $book([])->assertSessionHasErrors('appointment_time');
        $book(['appointment_time' => '18:00:00'])->assertSessionHasErrors('appointment_time');
        $book(['appointment_date' => '2026-12-29'])->assertSessionHasErrors('appointment_date');

        DoctorLeave::query()->create(['hospital_id' => $this->hospital->id, 'doctor_id' => $chamber->doctor_id, 'start_date' => '2026-12-28', 'end_date' => '2026-12-28', 'leave_type' => 'sick', 'status' => 'approved']);
        $book(['appointment_time' => '09:30:00'])->assertSessionHasErrors('appointment_date');
        $this->actingAs($this->owner)->getJson(route('hospital.appointments.slots', ['chamber_id' => $chamber->id, 'date' => '2026-12-28']))
            ->assertOk()->assertJsonPath('slots', []);

        $theirs = $this->chamber($this->otherHospital);
        $this->actingAs($this->owner)->post(route('hospital.appointments.store'), $this->booking($theirs, $second))->assertNotFound();
        $this->assertSame(1, Appointment::query()->count());
    }

    public function test_appointment_status_follows_the_day_and_the_queue(): void
    {
        $chamber = $this->chamber($this->hospital);
        $future = Appointment::factory()->create(['chamber_id' => $chamber->id, 'appointment_date' => '2026-12-28', 'appointment_time' => '09:00:00']);
        $today = Appointment::factory()->confirmed()->create(['chamber_id' => $chamber->id, 'appointment_date' => '2026-12-21', 'appointment_time' => '11:00:00']);
        $theirs = Appointment::factory()->create(['chamber_id' => $this->chamber($this->otherHospital)->id]);
        $change = fn (Appointment $appointment, string $status) => $this->actingAs($this->owner)->patch(route('hospital.appointments.status', $appointment), ['status' => $status]);

        $change($future, 'completed')->assertSessionHasErrors('appointment');
        $change($future, 'confirmed')->assertSessionHasNoErrors();
        $change($theirs, 'cancelled')->assertNotFound();
        $this->actingAs($this->owner)
            ->put(route('hospital.appointments.update', $future), ['appointment_date' => '2026-12-28', 'appointment_time' => '09:15:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame('09:15', $future->fresh()->appointment_time->format('H:i'));

        $token = QueueToken::factory()->for($chamber, 'chamber')->create(['appointment_id' => $today->id, 'patient_id' => $today->patient_id]);
        $change($today, 'completed')->assertSessionHasErrors('appointment');
        $token->update(['status' => 'cancelled']);
        $change($today, 'completed')->assertSessionHasNoErrors();
        $change($today, 'cancelled')->assertSessionHasErrors('appointment');

        $this->actingAs($this->owner)->get(route('hospital.appointments.index'))
            ->assertInertia(fn (Assert $page) => $page->has('appointments.data', 1)->where('appointments.data.0.status', 'completed'));
    }

    public function test_the_desk_registers_a_new_patient_without_making_a_second_record(): void
    {
        $person = ['name' => 'Karim', 'phone' => '01712345678', 'gender' => 'male', 'age' => 40];

        $uuid = $this->actingAs($this->owner)->postJson(route('hospital.appointments.patients.store'), $person)->assertCreated()->json('patient.uuid');
        $this->actingAs($this->owner)->postJson(route('hospital.appointments.patients.store'), $person)->assertConflict()->assertJsonPath('patients.0.uuid', $uuid);
        $this->assertSame(1, Patient::query()->count());
    }

    public function test_the_prescription_list_shows_the_hospitals_own_prescriptions(): void
    {
        $mine = Prescription::factory()->create(['chamber_id' => $this->chamber($this->hospital)->id]);
        Prescription::factory()->create(['chamber_id' => $this->chamber($this->otherHospital)->id]);

        $this->actingAs($this->owner)->get(route('hospital.prescriptions.index'))
            ->assertInertia(fn (Assert $page) => $page->has('prescriptions.data', 1)->where('prescriptions.data.0.number', $mine->prescription_number));
        $this->actingAs($this->userWithRole('Patient'))->get(route('hospital.prescriptions.index'))->assertForbidden();
    }

    public function test_the_report_counts_the_hospitals_own_blood_and_attendance(): void
    {
        $this->bloodStock($this->hospital, 'MINE');
        $this->bloodStock($this->otherHospital, 'THEIRS');
        $doctor = $this->chamber($this->hospital)->doctor;
        DoctorAttendance::factory()->create([
            'doctor_id'      => $doctor->id, 'hospital_id' => $this->hospital->id,
            'checked_in_at'  => '2026-12-21 09:00:00',
            'checked_out_at' => '2026-12-21 10:30:00',
        ]);

        $this->actingAs($this->owner)->get('/admin/hospital-reports?from=2026-12-01&to=2026-12-31&group_by=day')
            ->assertInertia(fn (Assert $page) => $page
                ->has('report.blood', 1)
                ->where('report.blood.0.in_stock', 1)
                ->where('report.blood.0.collected', 1)
                ->has('report.attendance', 1)
                ->where('report.attendance.0.hours', 1.5));

        $csv = $this->actingAs($this->owner)->get('/admin/hospital-reports/export/csv?from=2026-12-01&to=2026-12-31&group_by=day')->streamedContent();
        $this->assertStringContainsString('Blood group', $csv);
        $this->assertStringContainsString($doctor->name, $csv);
        $this->actingAs($this->owner)->get('/admin/hospital-reports/export/pdf?from=2026-12-01&to=2026-12-31&group_by=day')->assertOk();
    }

    public function test_an_administrator_can_add_a_doctor_with_one_full_name(): void
    {
        $user = User::query()->create(['name' => 'Dr. Asha Rahman', 'email' => 'asha@example.test', 'password' => 'x']);

        $this->assertSame(['Dr.', 'Asha Rahman', 'Dr. Asha Rahman'], [$user->first_name, $user->last_name, $user->name]);
        $user->update(['last_name' => 'Asha Khan']);
        $this->assertSame('Dr. Asha Khan', $user->fresh()->name);
    }

    private function chamber(Hospital $hospital): DoctorChamber
    {
        return DoctorChamber::factory()->for($hospital)->create([
            'doctor_id' => $this->userWithRole('Doctor')->id,
            'schedules' => [['day' => '1', 'start_time' => '09:00', 'end_time' => '13:00', 'slot_duration' => 15]],
        ]);
    }

    /**
     * @return array<string, string|int>
     */
    private function booking(DoctorChamber $chamber, Patient $patient): array
    {
        return ['chamber_id' => $chamber->id, 'patient' => $patient->uuid, 'appointment_date' => '2026-12-28', 'appointment_time' => '09:00:00'];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function doctorDetails(array $changes = []): array
    {
        return [
            'registration_no' => 'A-54321',
            'name'            => 'Dr. New',
            'email'           => 'new.doctor@example.test',
            'qualification'   => 'MBBS, FCPS',
            'specialization'  => 'Cardiology',
            'fee'             => 700,
            'schedules'       => [['day' => '1', 'start_time' => '09:00', 'end_time' => '13:00', 'slot_duration' => 15]],
            ...$changes,
        ];
    }

    /**
     * @return array{BloodBag, Physician}
     */
    private function bloodStock(Hospital $hospital, string $number, mixed $expiresAt = null): array
    {
        $unit = StorageUnit::query()->create(['name' => "Fridge {$number}", 'type' => 'refrigerator', 'is_active' => true, 'hospital_id' => $hospital->id]);
        $bag = BloodBag::query()->create([
            'bag_number'   => $number, 'batch_number' => 'B1', 'blood_group' => 'O+', 'component' => 'whole_blood', 'volume_ml' => 450,
            'collected_at' => now()->subDay(), 'expires_at' => $expiresAt ?? now()->addDays(30), 'storage_unit_id' => $unit->id, 'status' => 'available',
        ]);

        return [$bag, Physician::query()->create(['name' => "Dr. {$number}", 'is_active' => true, 'hospital_id' => $hospital->id])];
    }

    private function emergency(Hospital $hospital): EmergencyRequest
    {
        return EmergencyRequest::query()->create([
            'reference'    => 'EMR-1', 'hospital_id' => $hospital->id, 'requested_by' => $hospital->created_by, 'blood_group' => 'O+', 'component' => 'whole_blood',
            'units_needed' => 1, 'urgency' => 'urgent', 'radius_km' => 10, 'status' => 'open', 'broadcast_at' => now(), 'expires_at' => now()->addDay(),
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
