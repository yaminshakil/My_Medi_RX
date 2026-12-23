<?php

namespace Tests\Feature\Admin\Panel;

use App\Models\AiKnowledgeEntry;
use App\Models\AiSymptomRule;
use App\Models\DoctorChamber;
use App\Models\Manufacturer;
use App\Models\MedicationLog;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\PrescriptionFlag;
use App\Models\PrescriptionQrCode;
use App\Models\PrescriptionScan;
use App\Models\User;
use App\Services\Admin\PlatformAnalytics;
use App\Services\Admin\PrescriptionMonitor;
use App\Services\AiAssistant\ChatbotKnowledge;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Responses\Responses\CreateResponse;
use PHPUnit\Framework\Attributes\TestWith;

class InsightTest extends AdminPanelTestCase
{
    private function prescribe(User $doctor, Patient $patient, string $generic, int $copies = 1): Prescription
    {
        $prescription = Prescription::factory()->create(['doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'status' => 'issued']);
        $medicine = Medicine::query()->firstOrCreate(['generic_name' => $generic], [
            'doctor_id'       => $doctor->id, 'brand_name' => "Brand {$generic}", 'strength' => '5 mg', 'type' => 'Tablet', 'is_active' => 1,
            'manufacturer_id' => Manufacturer::query()->firstOrCreate(['company_name' => 'Test Pharma'], ['doctor_id' => $doctor->id])->id,
        ]);

        for ($i = 0; $i < $copies; $i++) {
            $prescription->medications()->create(['medicine_id' => $medicine->id, 'type' => 'Tablet', 'strength' => '5 mg', 'dosage' => '1+0+1', 'duration' => '7 days']);
        }

        return $prescription;
    }

    public function test_the_scan_flags_what_needs_a_look_and_nothing_else(): void
    {
        $first = $this->doctor('approved', 'A-1');
        $second = $this->doctor('approved', 'A-2');
        $patient = Patient::factory()->create();
        $ordinary = $this->prescribe($first, $patient, 'Paracetamol');
        $this->prescribe($first, $patient, 'Clonazepam');
        $repeat = $this->prescribe($second, $patient, 'Clonazepam');
        $twice = $this->prescribe($first, $patient, 'Omeprazole', 2);
        $unapproved = $this->prescribe($this->doctor('pending', 'A-3'), $patient, 'Cetirizine');

        app(PrescriptionMonitor::class)->scan();
        $rules = fn (Prescription $prescription): array => $prescription->flags()->orderBy('rule')->pluck('rule')->all();

        $this->assertSame([], $rules($ordinary));
        $this->assertSame(['controlled_medicine', 'repeat_controlled'], $rules($repeat));
        $this->assertSame(['duplicate_medicine'], $rules($twice));
        $this->assertSame(['unverified_doctor'], $rules($unapproved));

        $this->assertSame(0, app(PrescriptionMonitor::class)->scan());
    }

    public function test_a_doctor_who_writes_too_many_in_a_day_is_flagged_once(): void
    {
        config(['prescription-monitor.daily_limit' => 2]);
        $doctor = $this->doctor();
        Prescription::factory()->count(3)->create(['doctor_id' => $doctor->id]);

        app(PrescriptionMonitor::class)->scan();
        app(PrescriptionMonitor::class)->scan();
        $this->assertSame(1, PrescriptionFlag::query()->where('rule', 'busy_day')->count());
    }

    public function test_a_flag_is_reviewed_and_the_prescription_shows_its_history(): void
    {
        $prescription = $this->prescribe($this->doctor(), Patient::factory()->create(), 'Tramadol');
        $this->actingAs($this->admin);

        $this->get(route('admin.prescription-monitor.index', ['flagged' => 'open']))->assertInertia(fn (AssertableInertia $page) => $page->has('prescriptions.data', 1)->where('summary.openFlags', 1));
        $flag = $prescription->flags()->sole();
        $this->patch(route('admin.prescription-monitor.review', $flag), ['status' => 'dismissed', 'note' => 'Checked with the doctor'])->assertSessionHasNoErrors();
        $this->assertSame([$this->admin->id, 'dismissed'], [$flag->fresh()->reviewed_by, $flag->fresh()->status]);
        app(PrescriptionMonitor::class)->scan();
        $this->assertSame('dismissed', $flag->fresh()->status);

        $this->post(route('admin.prescription-monitor.flag', $prescription->id), ['severity' => 'high', 'reason' => 'Looks copied'])->assertSessionHasNoErrors();
        $prescription->delete();
        $this->get(route('admin.prescription-monitor.show', $prescription->id))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('prescription.status', 'deleted')->has('prescription.flags', 2)->where('history', fn ($history): bool => collect($history)->contains('action', 'Prescription written')));
    }

    public function test_a_scanned_code_is_counted_once_per_use(): void
    {
        $prescription = Prescription::factory()->create(['status' => 'issued']);
        $qr = PrescriptionQrCode::query()->create(['prescription_id' => $prescription->id, 'token' => (string) Str::uuid(), 'expires_at' => now()->addDay()]);

        $this->get(route('prescriptions.verify', $qr->token))->assertRedirect();
        $this->get(route('prescriptions.verify', $qr->token))->assertRedirect();
        $this->assertSame(1, PrescriptionScan::query()->count());

        $this->travel(11)->minutes();
        $this->get(route('prescriptions.verify', $qr->token));
        $this->assertSame(2, PrescriptionScan::query()->count());
    }

    #[TestWith(['daily', 30])]
    #[TestWith(['weekly', 12])]
    #[TestWith(['monthly', 12])]
    public function test_the_numbers_are_right(string $interval, int $points): void
    {
        $this->travelTo('2026-12-16 12:00:00');
        $patientUser = $this->person('Patient');
        $this->person('Patient', ['created_at' => now()->subYears(3)]);
        $doctor = $this->doctor();
        $patient = Patient::factory()->create(['user_id' => $patientUser->id]);

        foreach (['Dhaka', 'dhaka', 'Khulna'] as $city) {
            $chamber = DoctorChamber::factory()->create(['doctor_id' => $doctor->id, 'city' => $city]);
            $prescription = Prescription::factory()->create(['chamber_id' => $chamber->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id]);
        }

        PrescriptionScan::note($prescription->id, 'pharmacy', $doctor);
        PrescriptionScan::note($prescription->id, 'link');
        $course = fn (): PatientMedication => PatientMedication::query()->create(['patient_id' => $patient->id, 'medicine_name' => 'Napa', 'source' => 'manual', 'status' => 'completed', 'start_date' => today()->subDays(9), 'end_date' => today()->subDay()]);

        foreach ([['taken', 'taken', 'taken', 'taken', 'missed'], ['taken', 'missed', 'missed']] as $doses) {
            $medication = $course();

            foreach ($doses as $back => $status) {
                MedicationLog::query()->create(['patient_id' => $patient->id, 'patient_medication_id' => $medication->id, 'scheduled_date' => today()->subDays($back + 1), 'scheduled_at' => now()->subDays($back + 1), 'status' => $status]);
            }
        }

        $report = app(PlatformAnalytics::class)->report($interval);

        $this->assertCount($points, $report['growth']['series']);
        $this->assertSame([2, 1], [$report['growth']['totalPatients'], $report['growth']['series']->sum('patients')]);
        $this->assertSame(1, $report['growth']['series']->last()['doctors']);
        $this->assertSame([3, 2, 1], [$report['prescriptions']['inPeriod'], $report['prescriptions']['scans'], $report['prescriptions']['redeemed']]);
        $this->assertSame([['region' => 'Dhaka', 'total' => 2], ['region' => 'Khulna', 'total' => 1]], $report['regions']);
        $this->assertSame([5, 3, 62.5], [$report['adherence']['taken'], $report['adherence']['missed'], $report['adherence']['rate']]);
        $this->assertSame([2, 1, 50.0], [$report['adherence']['finishedCourses'], $report['adherence']['completedCourses'], $report['adherence']['completionRate']]);

        $this->actingAs($this->admin)->get(route('admin.analytics', ['interval' => $interval]))->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/Analytics')->where('report.interval', $interval));
    }

    public function test_every_report_downloads_in_both_formats(): void
    {
        $this->person('Patient', ['first_name' => '=HYPERLINK("x")', 'last_name' => '', 'name' => '=HYPERLINK("x")']);
        $this->prescribe($this->doctor(), Patient::factory()->create(), 'Tramadol');
        $this->actingAs($this->admin);

        foreach (['analytics', 'users', 'doctors', 'prescriptions', 'audit'] as $report) {
            $csv = $this->get(route('admin.platform-reports.download', [$report, 'csv']))->assertOk()->streamedContent();
            $this->assertGreaterThan(1, substr_count($csv, "\n"), $report);
            $this->assertStringStartsWith('%PDF', (string) $this->get(route('admin.platform-reports.download', [$report, 'pdf']))->assertOk()->getContent());

            if ($report === 'users') {
                $this->assertStringContainsString("'=HYPERLINK", $csv);
            }
        }

        $this->get('/admin/platform-reports/secrets/csv')->assertNotFound();
        $this->get(route('admin.platform-reports.download', ['users', 'csv', 'from' => '2026-05-02', 'to' => '2026-05-01']))->assertSessionHasErrors('to');
    }

    public function test_bangla_names_open_as_a_page_to_print(): void
    {
        $this->person('Patient', ['first_name' => 'রহিমা', 'last_name' => 'খাতুন', 'name' => 'রহিমা খাতুন']);

        $this->actingAs($this->admin)->get(route('admin.platform-reports.download', ['users', 'pdf']))->assertOk()->assertSee('রহিমা খাতুন')->assertSee('window.print()', false);
    }

    public function test_a_report_needs_the_permission_of_its_page(): void
    {
        $this->actingAs($this->staff(['staff.reports.export', 'staff.users.view']));

        $this->get(route('admin.platform-reports.download', ['users', 'csv']))->assertOk();
        $this->get(route('admin.platform-reports.download', ['audit', 'csv']))->assertForbidden();
        $this->get(route('admin.platform-reports.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('reports', ['users', 'doctors']));
    }

    public function test_the_admin_manages_what_the_chatbot_knows(): void
    {
        $this->actingAs($this->admin);
        $entry = ['title' => 'Dengue', 'category' => 'Fever', 'keywords' => ['dengue', 'ডেঙ্গু'], 'content' => 'Drink plenty of fluids.', 'is_active' => true];
        $rule = ['name' => 'Heart attack', 'symptoms' => ['chest pain', 'বুকে ব্যথা'], 'min_matches' => 1, 'urgency' => 'emergency', 'advice' => 'Call 999 now.', 'advice_bn' => 'এখনই ৯৯৯ নম্বরে কল করুন।', 'specialty' => null, 'is_active' => true];

        $this->post(route('admin.chatbot-knowledge.entries.store'), $entry)->assertSessionHasNoErrors();
        $this->post(route('admin.chatbot-knowledge.rules.store'), $rule)->assertSessionHasNoErrors();
        $this->post(route('admin.chatbot-knowledge.rules.store'), [...$rule, 'urgency' => 'whatever'])->assertSessionHasErrors('urgency');
        $this->put(route('admin.chatbot-knowledge.behaviour'), ['enabled' => true, 'tone' => 'simple', 'length' => 'short', 'instructions' => 'Mention our hotline.'])->assertSessionHasNoErrors();

        $this->postJson(route('admin.chatbot-knowledge.try'), ['message' => 'আমার বুকে ব্যথা'])->assertJsonPath('rules.0.name', 'Heart attack')->assertJsonPath('answer', 'এখনই ৯৯৯ নম্বরে কল করুন।');
        $this->postJson(route('admin.chatbot-knowledge.try'), ['message' => 'Is this dengue?'])->assertJsonPath('entries.0.title', 'Dengue')->assertJsonCount(0, 'rules');

        $prompt = app(ChatbotKnowledge::class)->prompt('I have chest pain and dengue');
        foreach (['Call 999 now.', 'Drink plenty of fluids.', 'Mention our hotline.', 'very simple words'] as $text) {
            $this->assertStringContainsString($text, $prompt);
        }

        $saved = AiKnowledgeEntry::query()->sole();
        $this->put(route('admin.chatbot-knowledge.entries.update', $saved), [...$entry, 'is_active' => false])->assertSessionHasNoErrors();
        $this->postJson(route('admin.chatbot-knowledge.try'), ['message' => 'dengue'])->assertJsonPath('answer', null);
        $this->delete(route('admin.chatbot-knowledge.entries.destroy', $saved));
        $this->delete(route('admin.chatbot-knowledge.rules.destroy', AiSymptomRule::query()->sole()));
        $this->assertSame([0, 0], [AiKnowledgeEntry::query()->count(), AiSymptomRule::query()->count()]);
    }

    public function test_a_keyword_is_found_only_at_the_start_of_a_word(): void
    {
        AiKnowledgeEntry::factory()->create(['keywords' => ['ear'], 'title' => 'Ear care']);
        $knowledge = app(ChatbotKnowledge::class);

        $this->assertCount(0, $knowledge->entriesFor('My heart beats fast'));
        $this->assertCount(1, $knowledge->entriesFor('My ears hurt'));
    }

    public function test_the_chatbot_answers_from_the_knowledge_base_without_an_ai_key(): void
    {
        config(['openai.api_key' => null]);
        AiKnowledgeEntry::factory()->create(['keywords' => ['dengue'], 'content' => 'Drink plenty of fluids.']);
        $this->actingAs($this->person('Patient'), 'api');

        $this->assertStringContainsString('Drink plenty', $this->postJson('/api/v1/ai-assistant/chat', ['message' => 'What about dengue?'])->assertOk()->json('data.reply'));
        $this->postJson('/api/v1/ai-assistant/chat', ['message' => 'Something else'])->assertOk()->assertJsonPath('data.reply', 'I have no information about this. Please talk to a doctor. In an emergency, call 999.');

        app(ChatbotKnowledge::class)->saveBehaviour(['enabled' => false, 'tone' => 'friendly', 'length' => 'short']);
        $this->postJson('/api/v1/ai-assistant/chat', ['message' => 'What about dengue?'])->assertStatus(503);
    }

    public function test_emergency_advice_comes_before_the_ai_answer(): void
    {
        config(['openai.api_key' => 'test']);
        OpenAI::fake([CreateResponse::fake()]);
        AiSymptomRule::factory()->create(['symptoms' => ['chest pain'], 'urgency' => 'emergency', 'advice' => 'Call 999 now.']);

        $reply = $this->actingAs($this->person('Patient'), 'api')->postJson('/api/v1/ai-assistant/chat', ['message' => 'I have chest pain'])->assertOk()->json('data.reply');
        $this->assertStringStartsWith('Call 999 now.', $reply);
        $this->assertGreaterThan(20, strlen($reply));
    }
}
