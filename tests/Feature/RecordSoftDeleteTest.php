<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Manufacturer;
use App\Models\MedicalSpecialty;
use App\Models\Medicine;
use App\Models\MenstrualCycleProfile;
use App\Models\Patient;
use App\Models\Pharmacy;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacySupplier;
use App\Models\PregnancyProfile;
use App\Models\Prescription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Models\Vaccine;
use App\Services\Eprescriptions\AppointmentNumberService;
use App\Services\Eprescriptions\PrescriptionNumberService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RecordSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::findOrCreate($role, 'web');

        return User::factory()->create()->assignRole($role);
    }

    /** @return array<string, mixed> */
    private function plan(): array
    {
        return ['name' => 'Gold', 'slug' => 'gold', 'price' => 100, 'billing_cycle' => 'monthly', 'duration_days' => 30, 'user_type' => 'All', 'features' => [], 'is_active' => true];
    }

    public function test_a_deleted_name_can_be_used_again_but_never_twice_at_once(): void
    {
        $this->actingAs($this->userWithRole('Admin'));
        $old = SubscriptionPlan::query()->create($this->plan());

        $this->postJson(route('admin.subscription-plans.store'), $this->plan())->assertJsonValidationErrors('slug');
        $this->deleteJson(route('admin.subscription-plans.destroy', $old))->assertOk();
        $this->postJson(route('admin.subscription-plans.store'), $this->plan())->assertSuccessful()->assertJsonMissingPath('data.live');

        $this->assertSoftDeleted($old);
        $this->assertSame(1, SubscriptionPlan::query()->where('slug', 'gold')->count());

        $this->expectException(UniqueConstraintViolationException::class);
        SubscriptionPlan::query()->create($this->plan());
    }

    public function test_a_new_profile_starts_clean_after_the_old_one_was_deleted(): void
    {
        $user = User::factory()->create();
        $cycle = MenstrualCycleProfile::query()->create(['user_id' => $user->id, 'cycle_length' => 28, 'period_length' => 5, 'is_active' => true]);
        $cycle->delete();
        $new = MenstrualCycleProfile::query()->firstOrCreate(['user_id' => $user->id], ['cycle_length' => 30, 'period_length' => 4, 'is_active' => true]);

        $this->assertNotSame($cycle->id, $new->id);
        $this->assertArrayNotHasKey('live', $new->fresh()->toArray());

        $user->delete();
        $this->assertSame(0, MenstrualCycleProfile::withTrashed()->where('user_id', $user->id)->count(), 'Closing the account erases private notes.');
        $this->assertSame(0, PregnancyProfile::withTrashed()->where('user_id', $user->id)->count());
    }

    public function test_a_bmdc_number_is_free_again_after_the_doctor_leaves(): void
    {
        $doctor = $this->userWithRole('Doctor');
        Doctor::query()->create(['user_id' => $doctor->id, 'registration_no' => 'A-55555']);
        $doctor->delete();

        Doctor::query()->create(['user_id' => $this->userWithRole('Doctor')->id, 'registration_no' => 'A-55555']);
        $this->assertSame(2, Doctor::withTrashed()->where('registration_no', 'A-55555')->count());
    }

    public function test_numbers_of_deleted_visits_and_prescriptions_are_not_given_out_again(): void
    {
        $visit = Appointment::factory()->create(['appointment_number' => app(AppointmentNumberService::class)->generate()]);
        $prescription = Prescription::factory()->create(['prescription_number' => app(PrescriptionNumberService::class)->generate()]);
        $visit->delete();
        $prescription->delete();

        $this->assertNotSame($visit->appointment_number, app(AppointmentNumberService::class)->generate());
        $this->assertNotSame($prescription->prescription_number, app(PrescriptionNumberService::class)->generate());
    }

    public function test_deleting_a_pharmacy_hides_what_it_had_and_keeps_the_papers_and_sales(): void
    {
        Storage::fake('local');
        $pharmacy = Pharmacy::factory()->create(['status' => 'approved']);
        $item = PharmacyInventoryItem::factory()->create(['pharmacy_id' => $pharmacy->id]);
        $supplier = PharmacySupplier::factory()->create(['pharmacy_id' => $pharmacy->id]);
        Storage::disk('local')->put('licence.pdf', 'x');
        $licence = $pharmacy->licenses()->create(['type' => 'drug_license', 'license_number' => 'L-1', 'document' => 'licence.pdf', 'expiry_date' => today()->addYear()]);
        $open = $pharmacy->prescriptionOrders()->create(['prescription_id' => Prescription::factory()->create()->id, 'status' => 'received', 'received_at' => now()]);
        $done = $pharmacy->prescriptionOrders()->create(['prescription_id' => Prescription::factory()->create()->id, 'status' => 'dispensed', 'received_at' => now()]);

        $this->actingAs($this->userWithRole('Admin'))->delete(route('admin.pharmacies.destroy', $pharmacy))->assertRedirect(route('admin.pharmacies.index'));

        foreach ([$pharmacy, $item, $supplier, $licence] as $record) {
            $this->assertSoftDeleted($record);
        }
        Storage::disk('local')->assertExists('licence.pdf');
        $this->assertSame('cancelled', $open->fresh()->status);
        $this->assertSame('dispensed', $done->fresh()->status);
        $this->assertSame($pharmacy->name, $done->fresh()->pharmacy->name);
        $this->get(route('admin.pharmacies.index'))->assertOk()->assertDontSee($pharmacy->name);
        $this->get(route('admin.inventory.index'))->assertOk();
    }

    public function test_removing_a_child_keeps_their_vaccinations_on_file(): void
    {
        $user = $this->userWithRole('Patient');
        $patient = Patient::query()->where('user_id', $user->id)->first() ?? Patient::factory()->create(['user_id' => $user->id]);
        $child = $patient->children()->create(['name' => 'Rafi', 'date_of_birth' => today()->subYear(), 'gender' => 'male']);
        $vaccine = Vaccine::query()->create(['name' => 'BCG', 'code' => 'BCG', 'is_active' => true]);
        $record = VaccinationRecord::query()->create(['uuid' => (string) Str::uuid(), 'patient_id' => $patient->id, 'patient_child_id' => $child->id, 'vaccine_id' => $vaccine->id, 'dose_number' => 1, 'status' => 'scheduled']);

        $this->actingAs($user, 'api')->deleteJson("/api/v1/patient/immunizations/children/{$child->id}")->assertOk();

        $this->assertSoftDeleted($child);
        $this->assertSoftDeleted($record);
        $this->assertSame(0, $patient->children()->count());
    }

    public function test_a_deleted_maker_or_specialty_cannot_be_chosen_and_old_names_still_show(): void
    {
        $admin = $this->userWithRole('Admin');
        $doctor = $this->userWithRole('Doctor');
        $maker = Manufacturer::query()->create(['company_name' => 'Old Pharma', 'doctor_id' => $doctor->id]);
        $medicine = Medicine::query()->create(['brand_name' => 'Oldcin', 'generic_name' => 'X', 'manufacturer_id' => $maker->id, 'doctor_id' => $doctor->id, 'type' => 'Tablet', 'strength' => '5 mg']);
        $maker->delete();

        $this->actingAs($doctor, 'api')->putJson("/api/v1/medicines/{$medicine->id}", ['manufacturer_id' => $maker->id])->assertJsonValidationErrors('manufacturer_id');
        $this->assertSame('Old Pharma', $medicine->fresh()->manufacturer->company_name);

        $parent = MedicalSpecialty::query()->create(['name' => 'Surgery']);
        $child = MedicalSpecialty::query()->create(['name' => 'Hand surgery', 'parent_id' => $parent->id]);
        $this->actingAs($admin, 'web')->delete(route('medical-specialties.destroy', $parent))->assertRedirect();
        $this->assertSoftDeleted($parent);
        $this->assertNull($child->fresh()->parent_id);
    }
}
