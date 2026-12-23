<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\Pharmacy;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyStockMovement;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\PharmacyNotice;
use App\Services\Eprescriptions\PrescriptionQrService;
use App\Services\Pharmacy\PharmacyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PharmacyCompletionTest extends TestCase
{
    use RefreshDatabase;

    private Pharmacy $pharmacy;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Admin', 'Pharmacy', 'Patient', 'Doctor'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->withoutVite();
        Notification::fake();
        $this->pharmacy = Pharmacy::factory()->for($this->user('Pharmacy'), 'owner')->create(['status' => 'approved']);
        $this->actingAs($this->pharmacy->owner);
    }

    public function test_medicines_without_stock_do_not_count_as_expired_and_level_zero_not_as_low(): void
    {
        PharmacyInventoryItem::factory()->for($this->pharmacy)->create(['stock_quantity' => 0, 'reorder_level' => 0, 'expiry_date' => today()->subDay()]);
        PharmacyInventoryItem::factory()->for($this->pharmacy)->create(['stock_quantity' => 0, 'reorder_level' => 5, 'expiry_date' => today()->addDay()]);

        $this->get(route('admin.inventory.index'))->assertInertia(fn (Assert $page) => $page
            ->where('stats.expiredItems', 0)->where('stats.expiringSoonItems', 0)
            ->where('stats.lowStockItems', 1)->where('stats.outOfStockItems', 2));
    }

    public function test_a_batch_number_typed_without_stock_is_kept_and_changes_are_recorded(): void
    {
        $this->post(route('admin.inventory.store'), ['medicine_name' => 'Napa', 'batch_number' => 'B-1', 'stock_quantity' => 0, 'reorder_level' => 5, 'expiry_date' => '2030-01-31'])->assertSessionHasNoErrors();
        $item = PharmacyInventoryItem::query()->sole();
        $this->get(route('admin.inventory.index'))->assertInertia(fn (Assert $page) => $page->where('inventory.data.0.batch_number', 'B-1'));

        $this->post(route('admin.inventory.receive', $item), ['quantity' => 10, 'batch_number' => 'B-1', 'expiry_date' => '2030-01-31'])->assertSessionHasNoErrors();
        $this->assertSame(1, $item->batches()->count());

        $this->put(route('admin.inventory.batches.update', [$item, $item->batches()->sole()->id]), ['batch_number' => 'B-2', 'expiry_date' => '2030-02-28'])->assertSessionHasNoErrors();
        $line = PharmacyStockMovement::query()->where('type', 'batch_edit')->sole();
        $this->assertSame([0, 10, 'Batch: B-1 → B-2; Expiry: 2030-01-31 → 2030-02-28', $this->pharmacy->user_id], [$line->quantity, $line->balance_after, $line->note, $line->user_id]);
    }

    public function test_a_discount_applies_from_its_quantity_and_only_on_its_days(): void
    {
        $item = PharmacyInventoryItem::factory()->for($this->pharmacy)->create(['discount_percentage' => 10, 'discount_min_quantity' => 20, 'discount_ends_on' => today()]);

        $this->assertSame(['0.00', '10.00'], [$item->discountFor(19), $item->discountFor(20)]);
        $this->travel(1)->days();
        $this->assertSame('0.00', $item->discountFor(20));
        $item->update(['discount_ends_on' => null, 'discount_starts_on' => today()->addDay()]);
        $this->assertSame('0.00', $item->discountFor(20));
    }

    public function test_the_owner_is_warned_before_a_licence_expires_and_administrators_once_it_has(): void
    {
        $this->withoutDefer();
        $admin = $this->user('Admin');
        $license = $this->pharmacy->licenses()->create(['license_number' => 'DL-1', 'license_type' => 'drug_license', 'status' => 'verified', 'document' => 'x.pdf', 'expiry_date' => today()->addDays(10)]);

        $this->artisan('pharmacies:check-licenses');
        $this->artisan('pharmacies:check-licenses');
        Notification::assertSentToTimes($this->pharmacy->owner, PharmacyNotice::class, 1);
        Notification::assertNothingSentTo($admin);

        $this->travel(11)->days();
        $this->artisan('pharmacies:check-licenses');
        $this->artisan('pharmacies:check-licenses');
        Notification::assertSentToTimes($this->pharmacy->owner, PharmacyNotice::class, 2);
        Notification::assertSentToTimes($admin, PharmacyNotice::class, 1);
        $this->assertSame('expired', $license->fresh()->status);
    }

    public function test_a_trade_licence_alone_is_not_enough_for_approval(): void
    {
        $license = $this->pharmacy->licenses()->create(['license_number' => 'T-1', 'license_type' => 'trade_license', 'status' => 'verified', 'document' => 'x.pdf']);
        $missing = fn (): ?string => app(PharmacyService::class)->missingForApproval($this->pharmacy);

        $this->assertStringContainsString('drug licence', $missing());
        $license->update(['license_type' => 'Drug licence']);
        $this->assertStringContainsString('pharmacist', $missing());
    }

    public function test_an_owner_can_have_only_one_pharmacy(): void
    {
        $this->actingAs($this->user('Admin'))
            ->post(route('admin.pharmacies.store'), ['user_id' => $this->pharmacy->user_id, 'name' => 'Second'])
            ->assertSessionHasErrors('user_id');
        $this->put(route('admin.pharmacies.update', $this->pharmacy), ['user_id' => $this->pharmacy->user_id, 'name' => 'Same owner'])->assertSessionHasNoErrors();
    }

    public function test_a_qr_code_opened_by_the_phones_camera_leads_a_pharmacy_to_the_order(): void
    {
        $prescription = Prescription::factory()->create(['patient_id' => Patient::factory(), 'status' => 'issued']);
        app(PrescriptionQrService::class)->generate($prescription);
        $token = $prescription->qrCodes()->sole()->token;

        $this->get(route('prescriptions.verify', $token))->assertRedirect(route('pharmacy.prescriptions.index', ['scan' => $token]));
        $this->get(route('pharmacy.prescriptions.index', ['scan' => $token]))->assertInertia(fn (Assert $page) => $page->where('scan', $token));
        $this->post(route('pharmacy.prescriptions.lookup'), ['code' => $token])->assertRedirect(route('pharmacy.prescriptions.show', $this->pharmacy->prescriptionOrders()->sole()->id));
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }
}
