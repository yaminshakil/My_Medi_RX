<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Pharmacy;
use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyPrescriptionOrder;
use App\Models\PharmacySupplier;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\PharmacyNotice;
use App\Services\Pharmacy\PharmacyStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PharmacyPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Admin', 'Pharmacy', 'Patient', 'Doctor', 'Hospital'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->withoutVite();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_a_pharmacy_registers_and_uploads_its_credentials_for_approval(): void
    {
        $admin = $this->user('Admin');
        $owner = $this->user('Pharmacy');

        $this->actingAs($owner)->get(route('admin.inventory.index'))->assertRedirect(route('pharmacy.profile'));
        $this->get(route('pharmacy.prescriptions.index'))->assertRedirect(route('pharmacy.profile'));
        $this->post(route('pharmacy.profile.save'), $this->details())->assertSessionHas('success');
        $this->actingAs($owner->refresh());

        $pharmacy = $owner->pharmacy()->with('address')->sole();
        $this->assertSame('pending', $pharmacy->status);
        $this->assertEquals(23.7808875, $pharmacy->address->latitude);

        $this->post(route('pharmacy.licenses.store'), [
            'license_number' => 'DL-1', 'license_type' => 'Drug licence', 'expiry_date' => today()->addYear()->toDateString(),
            'document'       => UploadedFile::fake()->create('licence.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        Notification::assertNotSentTo($admin, PharmacyNotice::class);

        $this->post(route('pharmacy.pharmacists.store'), [
            'name'                  => 'Asha', 'registration_number' => 'A-99',
            'registration_document' => UploadedFile::fake()->create('certificate.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        Notification::assertSentTo($admin, PharmacyNotice::class);

        $license = $pharmacy->licenses()->sole();
        $pharmacist = $pharmacy->pharmacists()->sole();
        $this->assertSame(['pending', 'pending', true], [$license->status, $pharmacist->status, $pharmacist->is_primary]);
        $this->get(route('pharmacy.licenses.document', $license))->assertOk()->assertDownload();
        $this->get(route('pharmacy.profile'))->assertInertia(fn (Assert $page) => $page->component('Pharmacy/Profile')
            ->has('licenses', 1)->has('pharmacists', 1)->where('pharmacy.status', 'pending'));

        // The administrator reads and edits the same day that was entered.
        $this->actingAs($admin)->get(route('admin.pharmacies.show', $pharmacy))->assertInertia(fn (Assert $page) => $page
            ->where('pharmacy.licenses.0.expiry_date', today()->addYear()->toDateString()));
        $this->actingAs($owner);

        // Someone else's papers stay closed.
        $other = Pharmacy::factory()->for($this->user('Pharmacy'), 'owner')->create();
        $this->actingAs($other->owner)->get(route('pharmacy.licenses.document', $license))->assertNotFound();
        $this->delete(route('pharmacy.pharmacists.destroy', $pharmacist))->assertNotFound();
    }

    public function test_the_owner_hears_the_decision_and_a_correction_goes_back_for_review(): void
    {
        $admin = $this->user('Admin');
        $pharmacy = $this->pharmacy('pending');

        $this->actingAs($admin)->patch(route('admin.pharmacies.status', $pharmacy), ['status' => 'rejected', 'rejection_reason' => 'Blurred scan.'])
            ->assertSessionHasNoErrors();
        Notification::assertSentTo($pharmacy->owner, PharmacyNotice::class, fn (PharmacyNotice $notice): bool => $notice->email && str_contains($notice->message, 'Blurred scan.'));

        $this->actingAs($pharmacy->owner)->post(route('pharmacy.profile.save'), $this->details());
        $this->assertSame('pending', $pharmacy->refresh()->status);
        $this->assertNull($pharmacy->rejection_reason);
    }

    public function test_an_approved_pharmacy_keeps_its_name_and_its_last_pharmacist(): void
    {
        $pharmacy = $this->pharmacy();
        $pharmacist = $pharmacy->pharmacists()->create(['name' => 'Asha', 'registration_document' => 'a.pdf', 'status' => 'verified']);
        $license = $pharmacy->licenses()->create(['license_number' => 'L1', 'license_type' => 'Drug', 'document' => 'l.pdf', 'status' => 'verified']);
        $name = $pharmacy->name;

        $this->actingAs($pharmacy->owner)->post(route('pharmacy.profile.save'), $this->details(['name' => 'Another name']))->assertSessionHasNoErrors();
        $this->assertSame([$name, '01712345678', 45], [$pharmacy->refresh()->name, $pharmacy->phone, $pharmacy->expiry_alert_days]);

        $this->delete(route('pharmacy.pharmacists.destroy', $pharmacist))->assertSessionHasErrors('credential');
        $this->delete(route('pharmacy.licenses.destroy', $license))->assertSessionHasErrors('credential');
        $this->assertModelExists($pharmacist);
        $this->assertModelExists($license);
    }

    public function test_a_suspended_pharmacy_cannot_upload_or_open_prescriptions(): void
    {
        $pharmacy = $this->pharmacy('suspended');

        $this->actingAs($pharmacy->owner)->post(route('pharmacy.profile.save'), $this->details())->assertForbidden();
        $this->get(route('pharmacy.prescriptions.index'))->assertRedirect(route('pharmacy.profile'));
    }

    public function test_an_order_goes_from_pending_to_dispensed(): void
    {
        $pharmacy = $this->pharmacy();
        [$prescription, $patient] = $this->prescription();
        $item = $this->stocked($pharmacy, ['medicine_name' => 'Napa', 'strength' => '500 mg'], [['B1', 5, 10], ['B2', 60, 10]]);

        $this->actingAs($patient)->post(route('patient.prescriptions.pharmacy.store', $prescription->uuid), ['pharmacy_id' => $pharmacy->id])
            ->assertSessionHas('success');
        Notification::assertSentTo($pharmacy->owner, PharmacyNotice::class);
        $order = PharmacyPrescriptionOrder::query()->sole();

        $this->actingAs($pharmacy->owner)->get(route('pharmacy.prescriptions.index'))
            ->assertInertia(fn (Assert $page) => $page->component('Pharmacy/Prescriptions/Index')->has('orders.data', 1)->where('counts.received', 1));
        $this->get(route('pharmacy.prescriptions.show', $order))->assertInertia(fn (Assert $page) => $page
            ->component('Pharmacy/Prescriptions/Show')
            ->where('order.medicines.0.name', 'Napa')
            ->where('order.medicines.0.generic', 'Paracetamol')
            ->where('order.medicines.0.dosage', '1+0+1')
            ->where('order.medicines.0.stock', []));

        $this->patch(route('pharmacy.prescriptions.process', $order))->assertSessionHas('success');
        $this->get(route('pharmacy.prescriptions.show', $order))->assertInertia(fn (Assert $page) => $page
            ->where('order.medicines.0.stock.0.id', $item->id)
            ->where('order.medicines.0.stock.0.same_strength', true)
            ->where('order.medicines.0.stock.0.available', 20));

        $this->patch(route('pharmacy.prescriptions.dispense', $order), ['items' => [['inventory_item_id' => $item->id, 'quantity' => 14]]])
            ->assertSessionHas('success');

        $this->assertSame('dispensed', $order->refresh()->status);
        $this->assertSame(6, $item->refresh()->stock_quantity);
        // The batch that expires first is used up first.
        $this->assertSame(['B1' => 0, 'B2' => 6], $item->batches()->pluck('quantity', 'batch_number')->all());
        $this->assertSame([-10, -4], $item->movements()->where('type', 'dispensed')->orderBy('id')->pluck('quantity')->all());
        $this->assertSame(2, $item->movements()->where('pharmacy_prescription_order_id', $order->id)->count());
        Notification::assertSentToTimes($patient, PharmacyNotice::class, 2);
        $this->get(route('pharmacy.prescriptions.bill', $order))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->patch(route('pharmacy.prescriptions.cancel', $order), ['reason' => 'Late'])->assertSessionHasErrors('order');
    }

    public function test_expired_stock_is_never_dispensed(): void
    {
        $pharmacy = $this->pharmacy();
        [$prescription] = $this->prescription();
        $item = $this->stocked($pharmacy, [], [['OLD', -1, 10], ['NEW', 60, 3]]);
        $order = $this->order($pharmacy, $prescription, 'processing');

        $this->actingAs($pharmacy->owner)
            ->patch(route('pharmacy.prescriptions.dispense', $order), ['items' => [['inventory_item_id' => $item->id, 'quantity' => 4]]])
            ->assertSessionHasErrors('order');
        $this->assertSame([13, 'processing'], [$item->refresh()->stock_quantity, $order->refresh()->status]);

        $this->patch(route('pharmacy.prescriptions.dispense', $order), ['items' => [['inventory_item_id' => $item->id, 'quantity' => 3]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['OLD' => 10, 'NEW' => 0], $item->batches()->pluck('quantity', 'batch_number')->all());
    }

    public function test_a_cancelled_order_can_go_to_another_pharmacy(): void
    {
        [$first, $second] = [$this->pharmacy(), $this->pharmacy()];
        [$prescription, $patient] = $this->prescription();
        $order = $this->order($first, $prescription);
        $send = fn () => $this->actingAs($patient)->post(route('patient.prescriptions.pharmacy.store', $prescription->uuid), ['pharmacy_id' => $second->id]);

        $send()->assertSessionHas('error');
        $this->actingAs($first->owner)->patch(route('pharmacy.prescriptions.cancel', $order), [])->assertSessionHasErrors('reason');
        $this->patch(route('pharmacy.prescriptions.cancel', $order), ['reason' => 'Out of stock'])->assertSessionHas('success');
        $this->assertSame(['cancelled', 'pharmacy', 'Out of stock'], [$order->refresh()->status, $order->cancelled_by, $order->cancel_reason]);
        Notification::assertSentTo($patient, PharmacyNotice::class, fn (PharmacyNotice $notice): bool => str_contains($notice->message, 'Out of stock'));

        $send()->assertSessionHas('success');
        $this->assertSame(1, $second->prescriptionOrders()->count());
        $this->actingAs($second->owner)->get(route('pharmacy.prescriptions.show', $order))->assertNotFound();
    }

    public function test_a_patient_can_take_an_order_back_only_before_it_is_prepared(): void
    {
        $pharmacy = $this->pharmacy();
        [$prescription, $patient] = $this->prescription();
        $order = $this->order($pharmacy, $prescription, 'processing');
        $url = route('patient.prescriptions.pharmacy.destroy', $prescription->uuid);

        $this->actingAs($patient)->delete($url)->assertSessionHas('error');
        $order->update(['status' => 'received']);
        $this->actingAs($this->prescription()[1])->delete($url)->assertNotFound();
        $this->actingAs($patient)->delete($url)->assertSessionHas('success');
        $this->assertSame(['cancelled', 'patient'], [$order->refresh()->status, $order->cancelled_by]);
        $this->get(route('prescriptions.index'))->assertInertia(fn (Assert $page) => $page
            ->where('prescriptions.data.0.latest_pharmacy_order.pharmacy.name', $pharmacy->name));
    }

    public function test_the_counter_lookup_needs_the_patients_digits_for_an_unshared_prescription(): void
    {
        $pharmacy = $this->pharmacy();
        [$prescription] = $this->prescription();
        $lookup = fn (array $data) => $this->actingAs($pharmacy->owner)->post(route('pharmacy.prescriptions.lookup'), ['number' => $prescription->prescription_number, ...$data]);

        $lookup([])->assertSessionHasErrors('number');
        $lookup(['mobile_digits' => '1111'])->assertSessionHasErrors('number');
        $this->assertDatabaseEmpty('pharmacy_prescription_orders');

        $lookup(['mobile_digits' => '5678'])->assertSessionHasNoErrors();
        $order = PharmacyPrescriptionOrder::query()->sole();
        $lookup([])->assertRedirect(route('pharmacy.prescriptions.show', $order));
    }

    public function test_guessing_the_digits_is_stopped_even_with_the_right_ones(): void
    {
        $pharmacy = $this->pharmacy();
        [$prescription] = $this->prescription();
        $lookup = fn (string $digits) => $this->actingAs($pharmacy->owner)->post(route('pharmacy.prescriptions.lookup'), ['number' => $prescription->prescription_number, 'mobile_digits' => $digits]);

        foreach (['0001', '0002', '0003', '0004', '0005', '5678'] as $digits) {
            $lookup($digits)->assertSessionHasErrors('number');
        }

        $this->assertDatabaseEmpty('pharmacy_prescription_orders');
    }

    public function test_a_qr_code_opens_the_prescription_unless_another_pharmacy_has_it(): void
    {
        [$first, $second] = [$this->pharmacy(), $this->pharmacy()];
        [$prescription] = $this->prescription();
        $token = (string) Str::uuid();
        $prescription->qrCodes()->create(['token' => $token, 'expires_at' => now()->addDay()]);
        $scan = fn (Pharmacy $pharmacy, string $code) => $this->actingAs($pharmacy->owner)->post(route('pharmacy.prescriptions.lookup'), ['code' => $code]);

        $scan($first, 'https://example.test/verify/'.Str::uuid())->assertSessionHasErrors('code');
        $scan($first, "https://example.test/verify/{$token}")->assertRedirect(route('pharmacy.prescriptions.show', PharmacyPrescriptionOrder::query()->sole()));
        $scan($second, $token)->assertSessionHasErrors('code');
        $this->assertDatabaseCount('pharmacy_prescription_orders', 1);
    }

    public function test_stock_is_received_from_a_supplier_adjusted_and_recorded(): void
    {
        $pharmacy = $this->pharmacy();
        $supplier = PharmacySupplier::factory()->for($pharmacy)->create();
        $foreign = PharmacySupplier::factory()->create();
        $item = PharmacyInventoryItem::factory()->for($pharmacy)->create();
        $delivery = ['quantity' => 40, 'batch_number' => 'AB12', 'expiry_date' => today()->addYear()->toDateString(), 'supplier_id' => $supplier->id, 'invoice_number' => 'INV-7', 'unit_cost' => '7.50'];

        $this->actingAs($pharmacy->owner)->post(route('admin.inventory.receive', $item), [...$delivery, 'supplier_id' => $foreign->id])->assertSessionHasErrors('supplier_id');
        $this->post(route('admin.inventory.receive', $item), [...$delivery, 'expiry_date' => today()->toDateString()])->assertSessionHasErrors('expiry_date');
        $this->post(route('admin.inventory.receive', $item), $delivery)->assertSessionHasNoErrors();
        $this->post(route('admin.inventory.receive', $item), $delivery)->assertSessionHasNoErrors();
        $this->assertSame(1, $item->batches()->count());

        $this->patch(route('admin.inventory.stock', $item), ['direction' => 'decrease', 'quantity' => 5, 'reason' => 'customer_return'])->assertSessionHasErrors('reason');
        $this->patch(route('admin.inventory.stock', $item), ['direction' => 'decrease', 'quantity' => 5, 'reason' => 'damaged', 'note' => 'Broken strip'])->assertSessionHasNoErrors();
        $this->patch(route('admin.inventory.stock', $item), ['direction' => 'increase', 'quantity' => 2, 'reason' => 'customer_return'])->assertSessionHasNoErrors();
        $this->assertSame(77, $item->refresh()->stock_quantity);
        $this->assertSame([40, 80, 75, 77], $item->movements()->orderBy('id')->pluck('balance_after')->all());

        $this->get(route('admin.inventory.show', $item))->assertInertia(fn (Assert $page) => $page->component('Admin/Inventory/Show')
            ->has('batches', 1)->has('movements.data', 4)->where('movements.data.3.invoice_number', 'INV-7'));
        $this->get(route('pharmacy.stock-history', ['search' => 'INV-7']))->assertInertia(fn (Assert $page) => $page->has('movements.data', 2));
        $this->get(route('pharmacy.suppliers.index'))->assertInertia(fn (Assert $page) => $page
            ->where('suppliers.data.0.deliveries', 2)->where('suppliers.data.0.invoices.0.number', 'INV-7'));

        // History keeps the supplier and the medicine.
        $this->delete(route('pharmacy.suppliers.destroy', $supplier));
        $this->assertFalse($supplier->refresh()->is_active);
        $this->delete(route('admin.inventory.destroy', $item))->assertSessionHasErrors('inventoryItem');

        $this->actingAs($this->pharmacy()->owner)->get(route('admin.inventory.show', $item))->assertForbidden();
        $this->post(route('admin.inventory.receive', $item), $delivery)->assertForbidden();
        $this->put(route('pharmacy.suppliers.update', $supplier), ['company_name' => 'Mine'])->assertNotFound();
    }

    public function test_medicine_details_and_a_single_batch_can_be_corrected(): void
    {
        $pharmacy = $this->pharmacy();

        $this->actingAs($pharmacy->owner)->post(route('admin.inventory.store'), [
            'medicine_name'  => 'Seclo', 'dosage_form' => 'capsule', 'manufacturer' => 'Square', 'regular_price' => '6', 'discount_percentage' => '5',
            'stock_quantity' => 10, 'reorder_level' => 2, 'batch_number' => 'S1', 'expiry_date' => today()->addMonth()->toDateString(),
        ])->assertSessionHasNoErrors();
        $item = $pharmacy->inventoryItems()->sole();
        $this->assertSame(['capsule', 'Square', 'S1'], [$item->dosage_form, $item->manufacturer, $item->batches()->sole()->batch_number]);

        $change = ['medicine_name' => 'Seclo', 'reorder_level' => 2, 'expiry_date' => today()->addYear()->toDateString()];
        $this->put(route('admin.inventory.update', $item), $change)->assertSessionHasNoErrors();
        $this->assertSame($change['expiry_date'], $item->batches()->sole()->expiry_date->toDateString());

        app(PharmacyStockService::class)->receive($item, 5, 'purchase', null, ['batch_number' => 'S2', 'expiry_date' => today()->addMonths(2)->toDateString()]);
        $this->put(route('admin.inventory.update', $item), [...$change, 'expiry_date' => today()->addYears(2)->toDateString()])->assertSessionHasErrors('expiry_date');
    }

    public function test_a_pharmacy_is_warned_once_about_low_stock_and_expiry(): void
    {
        $pharmacy = $this->pharmacy();
        $pharmacy->update(['expiry_alert_days' => 60]);
        $item = $this->stocked($pharmacy, ['reorder_level' => 5], [['E1', 50, 6]]);
        $sent = fn (string $type): int => Notification::sent($pharmacy->owner, PharmacyNotice::class, fn (PharmacyNotice $notice): bool => $notice->type === $type)->count();

        $this->artisan('pharmacies:send-stock-alerts')->assertSuccessful();
        $this->assertSame([0, 1], [$sent('pharmacy_low_stock'), $sent('pharmacy_expiry')]);

        // Selling below the level warns at once, without waiting for the daily check.
        $this->actingAs($pharmacy->owner)->patch(route('admin.inventory.stock', $item), ['direction' => 'decrease', 'quantity' => 2]);
        $this->artisan('pharmacies:send-stock-alerts');
        $this->assertSame([1, 1], [$sent('pharmacy_low_stock'), $sent('pharmacy_expiry')]);

        $this->patch(route('admin.inventory.stock', $item), ['direction' => 'increase', 'quantity' => 20]);
        $this->patch(route('admin.inventory.stock', $item), ['direction' => 'decrease', 'quantity' => 20]);
        $this->assertSame(2, $sent('pharmacy_low_stock'));
    }

    public function test_a_csv_with_the_new_columns_is_imported(): void
    {
        $pharmacy = $this->pharmacy();
        $csv = "pharmacy_id,medicine_name,generic_name,strength,regular_price,discount_percentage,stock_quantity,reorder_level,expiry_date,dosage_form,manufacturer,batch_number\n"
            ."{$pharmacy->id},Napa,Paracetamol,500 mg,1.20,0,100,10,".today()->addYear()->toDateString().",tablet,Beximco,N-1\n";

        $this->actingAs($pharmacy->owner)
            ->post(route('admin.inventory.import'), ['file' => UploadedFile::fake()->createWithContent('stock.csv', $csv)])
            ->assertSessionHasNoErrors();

        $item = $pharmacy->inventoryItems()->sole();
        $this->assertSame(['tablet', 'Beximco', 'N-1', 100], [$item->dosage_form, $item->manufacturer, $item->batches()->sole()->batch_number, $item->stock_quantity]);
        $this->assertStringContainsString('Beximco,N-1', $this->get(route('admin.inventory.export'))->streamedContent());
    }

    public function test_the_phone_app_has_the_same_abilities(): void
    {
        $pharmacy = $this->pharmacy();
        [$prescription, $patient] = $this->prescription();
        $item = PharmacyInventoryItem::factory()->for($pharmacy)->create();
        $this->actingAs($pharmacy->owner, 'api');

        $this->getJson('/api/v1/pharmacies/me')->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson('/api/v1/pharmacies/suppliers', ['company_name' => 'Square'])->assertCreated()->assertJsonPath('data.is_active', true);
        $this->postJson("/api/v1/pharmacies/inventory/{$item->id}/receive", ['quantity' => 9, 'batch_number' => 'A', 'expiry_date' => today()->addYear()->toDateString()])
            ->assertOk()->assertJsonPath('data.batches.0.quantity', 9);
        $this->patchJson("/api/v1/pharmacies/inventory/{$item->id}/stock", ['direction' => 'decrease', 'quantity' => 1, 'reason' => 'damaged'])->assertOk()->assertJsonPath('data.stock_quantity', 8);
        $this->getJson('/api/v1/pharmacies/stock-history')->assertOk()->assertJsonCount(2, 'data.data');

        $id = $this->postJson('/api/v1/pharmacies/prescriptions/lookup', ['prescription_number' => $prescription->prescription_number, 'mobile_digits' => '5678'])->assertOk()->json('data.id');
        $this->getJson('/api/v1/pharmacies/prescriptions')->assertJsonPath('data.0.patient.name', 'Rahim')->assertJsonPath('data.0.prescription.medications.0.generic_name', 'Paracetamol');
        $this->patchJson("/api/v1/pharmacies/prescriptions/{$id}/cancel", ['reason' => 'No stock'])->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->actingAs($patient, 'api')->getJson("/api/v1/patient/prescriptions/{$prescription->uuid}/pharmacy")
            ->assertOk()->assertJsonPath('data.cancel_reason', 'No stock');
        $this->actingAs($this->prescription()[1], 'api')->getJson("/api/v1/patient/prescriptions/{$prescription->uuid}/pharmacy")->assertNotFound();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole(Role::findByName($role, 'web'));

        return $user;
    }

    private function pharmacy(string $status = 'approved'): Pharmacy
    {
        return Pharmacy::factory()->for($this->user('Pharmacy'), 'owner')->create(['status' => $status]);
    }

    /**
     * @return array{0: Prescription, 1: User}
     */
    private function prescription(): array
    {
        $user = $this->user('Patient');
        $patient = Patient::factory()->create(['user_id' => $user->id, 'name' => 'Rahim', 'phone' => '01712345678']);
        $prescription = Prescription::factory()->create(['patient_id' => $patient->id, 'status' => 'issued']);
        $prescription->medications()->create([
            'medicine_id' => Medicine::query()->create(['brand_name' => 'Napa', 'generic_name' => 'Paracetamol', 'strength' => '500 mg', 'type' => 'Tablet', 'doctor_id' => $prescription->doctor_id])->id,
            'type'        => 'Tablet', 'strength' => '500mg', 'dosage' => '1+0+1', 'meal_time' => 'After meal', 'duration' => '7 days',
        ]);

        return [$prescription, $user];
    }

    private function order(Pharmacy $pharmacy, Prescription $prescription, string $status = 'received'): PharmacyPrescriptionOrder
    {
        return $pharmacy->prescriptionOrders()->create(['prescription_id' => $prescription->id, 'status' => $status, 'received_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: string, 1: int, 2: int}>  $batches  number, days until expiry, quantity
     */
    private function stocked(Pharmacy $pharmacy, array $attributes, array $batches): PharmacyInventoryItem
    {
        $item = PharmacyInventoryItem::factory()->for($pharmacy)->create($attributes);

        foreach ($batches as [$number, $days, $quantity]) {
            app(PharmacyStockService::class)->receive($item, $quantity, 'purchase', null, ['batch_number' => $number, 'expiry_date' => today()->addDays($days)->toDateString()]);
        }

        return $item->refresh();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function details(array $changes = []): array
    {
        return [
            'name'    => 'Green Pharmacy', 'phone' => '01712345678', 'expiry_alert_days' => 45,
            'address' => ['address_line_1' => 'House 1', 'district' => 'Dhaka', 'latitude' => '23.7808875', 'longitude' => '90.2792371'],
            ...$changes,
        ];
    }
}
