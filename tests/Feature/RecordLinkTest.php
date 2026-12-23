<?php

namespace Tests\Feature;

use App\Exceptions\PharmacyConflictException;
use App\Interfaces\Patients\PatientRepositoryInterface;
use App\Models\Doctor;
use App\Models\Manufacturer;
use App\Models\MedicalSpecialty;
use App\Models\MedicationSchedule;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\Pharmacy;
use App\Models\User;
use App\Models\Vaccine;
use App\Services\Pharmacy\PharmacyService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RecordLinkTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::findOrCreate($role, 'web');

        return User::factory()->create()->assignRole($role);
    }

    /** @param  class-string<Model>  $model */
    #[TestWith([Doctor::class])]
    #[TestWith([Patient::class])]
    #[TestWith([Pharmacy::class])]
    public function test_an_account_has_one_record_until_it_is_deleted(string $model): void
    {
        $user = User::factory()->create();
        $make = fn (): Model => $model === Doctor::class
            ? Doctor::query()->create(['user_id' => $user->id])
            : $model::factory()->create(['user_id' => $user->id]);
        $first = $make();

        try {
            DB::transaction($make);
            $this->fail('A second record was saved for the same account.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, $model::query()->where('user_id', $user->id)->count());
        }

        $first->delete();
        $this->assertArrayNotHasKey('live', $make()->fresh()->toArray());
    }

    public function test_patients_without_an_account_are_not_limited(): void
    {
        Patient::factory()->count(2)->create(['user_id' => null]);

        $this->assertSame(2, Patient::query()->whereNull('user_id')->count());
    }

    public function test_someone_sharing_a_mobile_number_gets_a_patient_record_of_their_own(): void
    {
        $owner = User::factory()->create(['mobile' => '01711111111']);
        $this->actingAs($this->userWithRole('Admin'));
        $add = fn (string $name): Patient => app(PatientRepositoryInterface::class)->create(['name' => $name, 'age' => 30, 'phone' => '01711111111', 'email' => null]);

        $this->assertSame($owner->id, $add('Rahim')->user_id);
        $this->assertNull($add('Karim')->user_id);
    }

    public function test_sending_the_doctor_profile_again_fills_in_the_same_profile(): void
    {
        $user = $this->userWithRole('Doctor');
        $doctor = Doctor::query()->create(['user_id' => $user->id, 'registration_no' => 'A-10001']);
        $specialty = MedicalSpecialty::query()->create(['name' => 'Cardiology']);

        $this->actingAs($user, 'api')->postJson('/api/v1/doctors', [
            'phone'              => '01822222222',
            'gender'             => 'female',
            'specialization'     => 'Cardiology',
            'working_institute'  => 'City Hospital',
            'designation'        => 'Consultant',
            'qualification'      => 'MBBS',
            'registration_no'    => 'A-10001',
            'specialization_ids' => [$specialty->id],
        ])->assertOk()->assertJsonPath('data.id', $doctor->id);

        $this->assertSame('01822222222', $doctor->refresh()->phone);
        $this->assertSame(1, Doctor::query()->where('user_id', $user->id)->count());
    }

    public function test_a_pharmacy_sent_twice_at_once_is_reported_not_repeated(): void
    {
        $owner = $this->userWithRole('Pharmacy');
        // The other request saves its pharmacy after this one has checked that there is none.
        Pharmacy::creating(function (Pharmacy $pharmacy) use ($owner): void {
            if ($pharmacy->name === 'Second') {
                Pharmacy::factory()->create(['user_id' => $owner->id, 'name' => 'First']);
            }
        });

        $this->expectException(PharmacyConflictException::class);
        app(PharmacyService::class)->register($owner, ['name' => 'Second', 'address' => []]);
    }

    public function test_a_patient_reaches_the_schedules_of_their_own_medicines(): void
    {
        [$mine, $theirs] = Patient::factory()->count(2)->create()->map(function (Patient $patient): MedicationSchedule {
            $medication = PatientMedication::query()->forceCreate(['patient_id' => $patient->id, 'medicine_name' => 'Napa', 'start_date' => today()]);

            return MedicationSchedule::query()->forceCreate(['patient_medication_id' => $medication->id, 'scheduled_time' => '08:00', 'dose_amount' => 1, 'dose_unit' => 'tablet', 'start_date' => today()]);
        });

        $this->assertSame([$mine->id], $mine->medication->patient->medicationSchedules()->pluck('medication_schedules.id')->all());
        $this->assertNotSame($mine->id, $theirs->id);
    }

    public function test_a_vaccine_takes_only_a_manufacturer_that_exists(): void
    {
        $this->actingAs($this->userWithRole('Admin'));
        $maker = Manufacturer::query()->create(['company_name' => 'Incepta', 'doctor_id' => User::factory()->create()->id]);
        $form = ['name' => 'BCG', 'is_active' => true];

        $this->post(route('admin.vaccines.store'), [...$form, 'manufacturer_id' => 'Incepta'])->assertSessionHasErrors('manufacturer_id');
        $this->post(route('admin.vaccines.store'), [...$form, 'manufacturer_id' => $maker->id + 1])->assertSessionHasErrors('manufacturer_id');
        $this->post(route('admin.vaccines.store'), [...$form, 'manufacturer_id' => (string) $maker->id])->assertSessionHasNoErrors();

        $vaccine = Vaccine::query()->sole();
        $this->assertSame('Incepta', $vaccine->manufacturer->name);

        $maker->delete();
        $this->put(route('admin.vaccines.update', $vaccine), [...$form, 'name' => 'BCG 2', 'manufacturer_id' => $maker->id])->assertSessionHasNoErrors();
        $this->post(route('admin.vaccines.store'), [...$form, 'manufacturer_id' => $maker->id])->assertSessionHasErrors('manufacturer_id');
        $this->post(route('admin.vaccines.store'), [...$form, 'manufacturer_id' => null])->assertSessionHasNoErrors();
    }

    public function test_an_import_skips_a_vaccine_with_an_unknown_manufacturer(): void
    {
        $this->actingAs($this->userWithRole('Admin'));
        $file = UploadedFile::fake()->createWithContent('vaccines.csv', "name,manufacturer_id\nBCG,999\nPolio,\n");

        $this->post(route('admin.vaccines.import'), ['file' => $file])->assertSessionHas('import_result.imported', 1);

        $this->assertSame(['Polio'], Vaccine::query()->pluck('name')->all());
    }
}
