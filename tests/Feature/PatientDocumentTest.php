<?php

namespace Tests\Feature;

use App\Enums\PatientDocumentCategory;
use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // NotifyAdminsOfSuccessfulPost looks up the Admin role after every successful POST.
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/patient-records')->assertRedirect('/login');
    }

    public function test_returns_403_for_a_signed_in_patient(): void
    {
        $this->actingAs($this->userWithRole('Patient'))
            ->get('/admin/patient-records')
            ->assertForbidden();
    }

    public function test_upload_stores_the_file_privately_with_its_details(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/documents", [
                'category'      => 'lab_report',
                'title'         => 'Complete blood count',
                'document_date' => '2026-12-01',
                'notes'         => 'Fasting sample',
                'file'          => UploadedFile::fake()->create('cbc.pdf', 300, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $document = PatientDocument::query()->sole();
        $this->assertSame($hospital->id, $document->hospital_id);
        $this->assertSame($patient->id, $document->patient_id);
        $this->assertSame(PatientDocumentCategory::LabReport, $document->category);
        $this->assertSame('cbc.pdf', $document->original_name);
        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertSame($owner->id, $document->uploaded_by);
        $this->assertStringStartsWith("patient-documents/{$hospital->id}/{$patient->id}/", $document->file_path);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_upload_refuses_files_that_are_not_pdfs_or_images(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/documents", [
                'category' => 'lab_report',
                'title'    => 'Report',
                'file'     => UploadedFile::fake()->create('report.html', 10, 'text/html'),
            ])
            ->assertSessionHasErrors(['file' => 'Upload a PDF or an image (JPG, PNG or WebP).']);

        $this->assertDatabaseCount('patient_documents', 0);
    }

    public function test_upload_refuses_files_over_20_mb_and_requires_a_title(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);

        $this->actingAs($owner)
            ->post("/admin/patient-records/{$patient->uuid}/documents", [
                'category' => 'imaging',
                'file'     => UploadedFile::fake()->create('ct.pdf', 20481, 'application/pdf'),
            ])
            ->assertSessionHasErrors([
                'file'  => 'The file must be 20 MB or smaller.',
                'title' => 'Give the document a title, e.g. "CBC" or "Chest X-ray".',
            ]);
    }

    public function test_a_patient_new_to_the_hospital_needs_their_exact_phone_or_number(): void
    {
        [$owner] = $this->hospitalAccount();
        $stranger = Patient::factory()->create(['phone' => '01900000001']);
        $upload = fn (array $query = []) => $this->actingAs($owner)->post(
            "/admin/patient-records/{$stranger->uuid}/documents?".http_build_query($query),
            ['category' => 'other', 'title' => 'Referral', 'file' => UploadedFile::fake()->create('ref.pdf', 20, 'application/pdf')],
        );

        $this->actingAs($owner)->get("/admin/patient-records/{$stranger->uuid}")->assertNotFound();
        $upload()->assertNotFound();
        $upload(['lookup' => '0190000'])->assertNotFound();

        $this->actingAs($owner)->get("/admin/patient-records/{$stranger->uuid}?lookup=01900000001")->assertOk();
        $upload(['lookup' => $stranger->patient_number])->assertSessionHasNoErrors();

        // Once the hospital holds a record for the patient, no lookup is needed.
        $this->actingAs($owner)->get("/admin/patient-records/{$stranger->uuid}")->assertOk();
    }

    public function test_record_page_only_lists_this_hospitals_documents(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = $this->visitedPatient($hospital);
        PatientDocument::factory()->for($hospital)->for($patient)->create(['title' => 'Our lipid profile']);
        PatientDocument::factory()->for($patient)->create(['title' => 'Elsewhere MRI']);

        $this->actingAs($owner)
            ->get("/admin/patient-records/{$patient->uuid}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Hospitals/PatientRecords/Show')
                ->has('documents', 1)
                ->where('documents.0.title', 'Our lipid profile')
                ->missing('documents.0.file_path')
            );
    }

    public function test_file_is_shown_inline_or_downloaded_with_safe_headers(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $document = $this->storedDocument($hospital);

        $inline = $this->actingAs($owner)->get("/admin/patient-records/documents/{$document->id}/file");
        $inline->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', $inline->headers->get('Content-Disposition'));

        $download = $this->actingAs($owner)->get("/admin/patient-records/documents/{$document->id}/file?download=1");
        $this->assertStringStartsWith('attachment', $download->headers->get('Content-Disposition'));
    }

    public function test_hospital_account_gets_404_for_another_hospitals_document(): void
    {
        [$owner] = $this->hospitalAccount();
        $elsewhere = $this->storedDocument(Hospital::factory()->create());

        $this->actingAs($owner)->get("/admin/patient-records/documents/{$elsewhere->id}/file")->assertNotFound();
        $this->actingAs($owner)->delete("/admin/patient-records/documents/{$elsewhere->id}")->assertNotFound();

        $this->assertNotSoftDeleted($elsewhere);
    }

    public function test_removing_a_document_keeps_the_file(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $document = $this->storedDocument($hospital);

        $this->actingAs($owner)
            ->delete("/admin/patient-records/documents/{$document->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSoftDeleted($document);
        Storage::disk('local')->assertExists($document->file_path);
    }

    public function test_search_matches_partly_only_among_this_hospitals_patients(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $known = $this->visitedPatient($hospital, ['name' => 'Karim Uddin']);
        $stranger = Patient::factory()->create(['name' => 'Karim Ahmed', 'phone' => '01822222222']);

        $this->actingAs($owner)
            ->get('/admin/patient-records?search=Karim')
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 1)
                ->where('patients.data.0.uuid', $known->uuid)
            );

        $this->actingAs($owner)
            ->get('/admin/patient-records?search=01822222222')
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 1)
                ->where('patients.data.0.uuid', $stranger->uuid)
            );
    }

    public function test_prescriptions_from_this_hospital_can_be_viewed_but_not_others(): void
    {
        [$owner, $hospital] = $this->hospitalAccount();
        $patient = Patient::factory()->create();
        $ours = Prescription::factory()->for($patient)->create(['chamber_id' => DoctorChamber::factory()->for($hospital)->create()->id]);
        $theirs = Prescription::factory()->for($patient)->create();

        $this->actingAs($owner)
            ->get("/admin/patient-records/{$patient->uuid}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('prescriptions', 1)
                ->where('prescriptions.0.uuid', $ours->uuid)
            );

        $this->actingAs($owner)->get("/admin/patient-records/{$patient->uuid}/prescriptions/{$ours->uuid}")->assertOk();
        $this->actingAs($owner)->get("/admin/patient-records/{$patient->uuid}/prescriptions/{$theirs->uuid}")->assertNotFound();
    }

    /**
     * @return array{0: User, 1: Hospital}
     */
    private function hospitalAccount(): array
    {
        $owner = $this->userWithRole('Hospital');

        return [$owner, Hospital::factory()->ownedBy($owner)->create()];
    }

    /**
     * A patient who has had an appointment at the hospital.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function visitedPatient(Hospital $hospital, array $attributes = []): Patient
    {
        $patient = Patient::factory()->create($attributes);
        Appointment::factory()->for(DoctorChamber::factory()->for($hospital), 'chamber')->for($patient)->create();

        return $patient;
    }

    private function storedDocument(Hospital $hospital): PatientDocument
    {
        $document = PatientDocument::factory()->for($hospital)->create(['file_path' => "patient-documents/{$hospital->id}/cbc.pdf"]);
        Storage::disk('local')->put($document->file_path, '%PDF-1.4 test');

        return $document;
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']));

        return $user;
    }
}
