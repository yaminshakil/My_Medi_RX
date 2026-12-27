<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;

/** Gives a menu link its Bangla name. A name an administrator already gave it stays. */
class MenuBanglaSeeder extends Seeder
{
    /**
     * By English name: several links have no address, and some share one.
     */
    private const NAMES = [
        'Dashboard'           => 'ড্যাশবোর্ড',
        'Doctors'             => 'ডাক্তার',
        'Patients'            => 'রোগী',
        'Users'               => 'ব্যবহারকারী',
        'Roles'               => 'ভূমিকা',
        'Permissions'         => 'অনুমতি',
        'Medicines'           => 'ওষুধ',
        'Menus'               => 'মেনু',
        'Create Menu'         => 'নতুন মেনু',
        'System Settings'     => 'সিস্টেম সেটিংস',
        'MedicalSpecialties'  => 'চিকিৎসা বিশেষত্ব',
        'Medical Specialties' => 'চিকিৎসা বিশেষত্ব',
        'Manufacturers'       => 'প্রস্তুতকারক',
        'Subscription Plans'  => 'সাবস্ক্রিপশন প্ল্যান',
        'Pharmacies'          => 'ফার্মেসি',
        'Inventory & Stock'   => 'ইনভেন্টরি ও স্টক',
        'Hospital Reports'    => 'হাসপাতালের রিপোর্ট',
        'OPD Queue'           => 'ওপিডি সিরিয়াল',
        'Patient Records'     => 'রোগীর রেকর্ড',
        'Departments'         => 'বিভাগ',
        'Doctor Roster'       => 'ডাক্তারের রোস্টার',
        'Pharmacy Analytics'  => 'ফার্মেসির পরিসংখ্যান',
    ];

    public function run(): void
    {
        foreach (Menu::query()->whereIn('name', array_keys(self::NAMES))->get() as $menu) {
            if (blank($menu->getTranslations('name')['bn'] ?? null)) {
                $menu->setTranslation('name', 'bn', self::NAMES[$menu->name]);
            }
        }
    }
}
