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
            'appointment'     => ['Rahim booked an appointment for 5 Dec 2026, 3:30 pm.', 'Rahim অ্যাপয়েন্টমেন্ট নিয়েছেন: ৫ ডিসেম্বর ২০২৬, দুপুর ৩:৩০।'],
            'registration'    => ['Rahim Uddin registered as a Doctor.', 'Rahim Uddin নিবন্ধন করেছেন (ডাক্তার)।'],
            'technical'       => ['The Generated:: O Xs Lm action completed successfully.', 'কাজটি সফলভাবে সম্পন্ন হয়েছে।'],
            'logout'          => ['The Logout action completed successfully.', 'সফলভাবে সাইন আউট হয়েছে।'],
            'low stock'       => ['Napa, Ace and 3 more. Order more to avoid running out.', 'Napa, Ace এবং আরও ৩টি। শেষ হওয়ার আগে অর্ডার করুন।'],
            'low stock count' => ['Napa (5 left). Order more to avoid running out.', 'Napa (৫টি বাকি)। শেষ হওয়ার আগে অর্ডার করুন।'],
            'medicine expiry' => ['Napa batch B 12 expires on 5 Jan 2027, Ace expired on 3 Dec 2026 and 2 more.', 'Napa (ব্যাচ B 12) – মেয়াদ শেষ হবে ৫ জানুয়ারি ২০২৭, Ace – মেয়াদ শেষ হয়েছে ৩ ডিসেম্বর ২০২৬ এবং আরও ২টি।'],
            'blood expiry'    => ['2 unit(s) expired and left stock. A+ Platelets: 3 unit(s), earliest 30 Dec 2026, 6:00 am', '২ ব্যাগের মেয়াদ শেষ, স্টক থেকে বাদ দেওয়া হয়েছে। A+ প্লাটিলেট: ৩ ব্যাগ, প্রথম মেয়াদ শেষ ৩০ ডিসেম্বর ২০২৬, সকাল ৬:০০'],
            'licence expiry'  => ['Licence DL-9 expires on 5 Jan 2027. Renew it and upload the new document.', 'লাইসেন্স DL-9-এর মেয়াদ ৫ জানুয়ারি ২০২৭ তারিখে শেষ হবে। নবায়ন করে নতুন কাগজ দিন।'],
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

    public function test_older_appointment_notifications_use_the_same_date_format(): void
    {
        $this->assertSame('Rahim booked an appointment for 5 Dec 2026, 3:30 pm.', BanglaText::notification('Rahim booked an appointment for Dec 5, 2026 at 3:30 PM.'));
        $this->assertSame('Rahim booked an appointment for 5 Dec 2026.', BanglaText::notification('Rahim booked an appointment for Dec 5, 2026.'));

        app()->setLocale('bn');
        $this->assertSame('Rahim অ্যাপয়েন্টমেন্ট নিয়েছেন: ৫ ডিসেম্বর ২০২৬, দুপুর ৩:৩০।', BanglaText::notification('Rahim booked an appointment for Dec 5, 2026 at 3:30 PM.'));
    }

    public function test_the_app_receives_the_exact_date_of_a_notification(): void
    {
        $this->travelTo('2026-12-05 15:30:00');
        $user = User::factory()->create();
        $user->notifyNow(new PharmacyNotice('x', 'New prescription received', 'Hello', '/'), ['database']);

        $this->actingAs($user, 'api')->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.dateTime', '5 Dec 2026, 3:30 pm')
            ->assertJsonPath('data.0.createdAt', '2026-12-05T15:30:00+06:00');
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
