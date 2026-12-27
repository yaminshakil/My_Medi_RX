<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Menu;
use App\Models\Patient;
use App\Models\Pharmacy;
use App\Models\User;
use App\Notifications\PharmacyNotice;
use App\Services\BanglaText;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MenuBanglaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_menu_link_has_a_bangla_name(): void
    {
        $this->seed(DatabaseSeeder::class);

        $missing = Menu::query()->get()
            ->reject(fn (Menu $menu): bool => preg_match('/\p{Bengali}/u', $menu->getTranslations('name')['bn'] ?? '') === 1);

        $this->assertSame([], $missing->pluck('name')->all());
    }

    public function test_a_name_an_administrator_gave_stays(): void
    {
        $menu = Menu::query()->create(['slug' => '/admin/users', 'name' => 'Users', 'menu_method' => 'get', 'order_by' => 1]);
        $menu->setTranslation('name', 'bn', 'সদস্য');

        $this->seed(MenuBanglaSeeder::class);

        $this->assertSame('সদস্য', $menu->getTranslations('name')['bn']);
    }

    public function test_the_hospital_activity_follows_the_chosen_language(): void
    {
        foreach (['Hospital', 'Doctor'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $this->travelTo('2026-12-15 10:00:00');
        $owner = User::factory()->create()->assignRole('Hospital');
        $hospital = Hospital::factory()->ownedBy($owner)->create();
        $chamber = DoctorChamber::factory()->for($hospital)->create(['doctor_id' => User::factory()->create(['first_name' => 'Mina', 'last_name' => 'Roy'])->id]);
        Appointment::factory()->for($chamber, 'chamber')->for(Patient::factory()->create(['name' => 'Rahima']))->create(['appointment_date' => today()]);

        $this->actingAs($owner)->withSession(['locale' => 'bn'])->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('live.activity.0.title', 'নতুন অ্যাপয়েন্টমেন্ট: Rahima')
                ->where('live.activity.0.detail', 'Mina Roy, ১৫ ডিসেম্বর'));

        $this->actingAs($owner)->withSession(['locale' => 'en'])->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('live.activity.0.title', 'New appointment: Rahima')
                ->where('live.activity.0.detail', 'with Mina Roy on 15 Dec'));
    }

    public function test_stored_notifications_are_shown_in_the_chosen_language(): void
    {
        Role::findOrCreate('Pharmacy', 'web');
        $owner = User::factory()->create()->assignRole('Pharmacy');
        Pharmacy::factory()->for($owner, 'owner')->create();
        $owner->notifyNow(new PharmacyNotice('x', 'New prescription received', 'Prescription RX-12 is waiting for your review.', '/'), ['database']);

        $this->actingAs($owner)->withSession(['locale' => 'bn'])->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('notifications.items.0.title', 'নতুন প্রেসক্রিপশন এসেছে')
                ->where('notifications.items.0.message', 'প্রেসক্রিপশন RX-12 আপনার দেখার অপেক্ষায়।'));
        $this->actingAs($owner)->withSession(['locale' => 'en'])->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('notifications.items.0.title', 'New prescription received'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function messages(): array
    {
        return [
            'appointment'     => ['Rahim booked an appointment for Dec 5, 2026 at 3:30 PM.', 'Rahim অ্যাপয়েন্টমেন্ট নিয়েছেন: ৫ ডিসেম্বর ২০২৬, দুপুর ৩:৩০।'],
            'registration'    => ['Rahim Uddin registered as a Doctor.', 'Rahim Uddin নিবন্ধন করেছেন (ডাক্তার)।'],
            'technical'       => ['The Generated:: O Xs Lm action completed successfully.', 'কাজটি সফলভাবে সম্পন্ন হয়েছে।'],
            'logout'          => ['The Logout action completed successfully.', 'সফলভাবে সাইন আউট হয়েছে।'],
            'low stock'       => ['Napa, Ace and 3 more. Order more to avoid running out.', 'Napa, Ace এবং আরও ৩টি। শেষ হওয়ার আগে অর্ডার করুন।'],
            'an announcement' => ['Closed on Friday.', 'Closed on Friday.'],
        ];
    }

    #[DataProvider('messages')]
    public function test_a_notification_keeps_its_details_in_bangla(string $english, string $bangla): void
    {
        app()->setLocale('bn');
        $this->assertSame($bangla, BanglaText::notification($english));

        app()->setLocale('en');
        $this->assertSame($english, BanglaText::notification($english));
    }

    public function test_every_notification_pattern_is_valid(): void
    {
        foreach (trans('notifications', [], 'bn') as $pattern => $bangla) {
            $this->assertNotFalse(@preg_match($pattern, ''), $pattern);
            preg_match_all('/:(\w+)/', $bangla, $names);
            foreach ($names[1] as $name) {
                $this->assertStringContainsString("(?<{$name}>", $pattern);
            }
        }
    }
}
