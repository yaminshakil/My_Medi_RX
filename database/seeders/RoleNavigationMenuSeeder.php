<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Gives doctors, patients, pharmacies and hospitals side menu links to the
 * pages they use, and removes the ones that are not for them: the doctor list
 * from doctors, and the patient list (which they cannot open) from patients.
 * Admins only gain the vaccination timetable. Safe to run more than once.
 */
class RoleNavigationMenuSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * @var array<string, array{name: string, bn: string, icon: string, order: int, roles: list<string>}>
     */
    private const MENUS = [
        '/admin/dashboard'              => ['name' => 'Dashboard', 'bn' => 'ড্যাশবোর্ড', 'icon' => 'LayoutDashboard', 'order' => 0, 'roles' => ['Doctor', 'Patient', 'Pharmacy', 'Hospital']],
        '/admin/appointments'           => ['name' => 'Appointments', 'bn' => 'অ্যাপয়েন্টমেন্ট', 'icon' => 'CalendarDays', 'order' => 1, 'roles' => ['Doctor', 'Patient']],
        '/admin/prescriptions'          => ['name' => 'Prescriptions', 'bn' => 'প্রেসক্রিপশন', 'icon' => 'ClipboardList', 'order' => 2, 'roles' => ['Doctor', 'Patient']],
        '/doctor/reports'               => ['name' => 'Statistics & Reports', 'bn' => 'পরিসংখ্যান ও রিপোর্ট', 'icon' => 'ChartColumn', 'order' => 4, 'roles' => ['Doctor']],
        '/doctor/attendance'            => ['name' => 'Attendance', 'bn' => 'উপস্থিতি', 'icon' => 'MapPinCheck', 'order' => 5, 'roles' => ['Doctor']],
        '/admin/doctor-attendance'      => ['name' => 'Doctor Attendance', 'bn' => 'ডাক্তারের উপস্থিতি', 'icon' => 'MapPinCheck', 'order' => 6, 'roles' => ['Admin', 'Hospital']],
        '/admin/hospitals'              => ['name' => 'Hospital Profile', 'bn' => 'হাসপাতালের প্রোফাইল', 'icon' => 'Building2', 'order' => 10, 'roles' => ['Hospital']],
        '/admin/hospital-doctors'       => ['name' => 'Hospital Doctors', 'bn' => 'হাসপাতালের ডাক্তার', 'icon' => 'Stethoscope', 'order' => 3, 'roles' => ['Admin', 'Hospital']],
        '/admin/hospital-appointments'  => ['name' => 'Hospital Appointments', 'bn' => 'হাসপাতালের অ্যাপয়েন্টমেন্ট', 'icon' => 'CalendarDays', 'order' => 2, 'roles' => ['Admin', 'Hospital', 'Receptionist']],
        '/admin/opd-queue'              => ['name' => 'OPD Queue', 'bn' => 'ওপিডি সিরিয়াল', 'icon' => 'ListOrdered', 'order' => 1, 'roles' => ['Receptionist', 'Nurse']],
        '/admin/patient-records'        => ['name' => 'Patient Records', 'bn' => 'রোগীর রেকর্ড', 'icon' => 'FolderHeart', 'order' => 3, 'roles' => ['Nurse']],
        '/admin/hospital-team'          => ['name' => 'Receptionists & Nurses', 'bn' => 'রিসেপশনিস্ট ও নার্স', 'icon' => 'Users', 'order' => 4, 'roles' => ['Admin', 'Hospital']],
        '/admin/hospital-prescriptions' => ['name' => 'Hospital Prescriptions', 'bn' => 'হাসপাতালের প্রেসক্রিপশন', 'icon' => 'ClipboardList', 'order' => 4, 'roles' => ['Admin', 'Hospital']],
        '/blood-bank'                   => ['name' => 'Blood Bank', 'bn' => 'ব্লাড ব্যাংক', 'icon' => 'Droplet', 'order' => 5, 'roles' => ['Admin', 'Hospital']],
        '/admin/settings/devices'       => ['name' => 'Fingerprint Sign-in', 'bn' => 'আঙুলের ছাপে সাইন ইন', 'icon' => 'Fingerprint', 'order' => 9, 'roles' => ['Doctor']],
        '/patient/family'               => ['name' => 'Family Access', 'bn' => 'পরিবারের সঙ্গে শেয়ার', 'icon' => 'HeartHandshake', 'order' => 8, 'roles' => ['Patient']],
        '/admin/chambers'               => ['name' => 'Chambers', 'bn' => 'চেম্বার', 'icon' => 'Building2', 'order' => 8, 'roles' => ['Doctor']],
        '/admin/medical-specialties'    => ['name' => 'Medical Specialties', 'bn' => 'চিকিৎসা বিশেষত্ব', 'icon' => 'Stethoscope', 'order' => 9, 'roles' => ['Doctor']],
        '/admin/doctor/profile'         => ['name' => 'My Profile', 'bn' => 'আমার প্রোফাইল', 'icon' => 'UserRound', 'order' => 10, 'roles' => ['Doctor']],
        '/patient/medicines'            => ['name' => 'My Medicines', 'bn' => 'আমার ওষুধ', 'icon' => 'Pill', 'order' => 1, 'roles' => ['Patient']],
        '/patient/vaccinations'         => ['name' => 'Vaccinations', 'bn' => 'টিকা', 'icon' => 'Syringe', 'order' => 3, 'roles' => ['Patient']],
        '/patient/blood-bank'           => ['name' => 'Blood Bank', 'bn' => 'ব্লাড ব্যাংক', 'icon' => 'Droplet', 'order' => 4, 'roles' => ['Patient']],
        '/patient/assistant'            => ['name' => 'Health Assistant', 'bn' => 'স্বাস্থ্য সহকারী', 'icon' => 'Bot', 'order' => 5, 'roles' => ['Patient']],
        '/admin/pediatric-dose'         => ['name' => 'Child Dose Calculator', 'bn' => 'শিশুর ডোজ ক্যালকুলেটর', 'icon' => 'Baby', 'order' => 6, 'roles' => ['Patient']],
        '/patient/nearby'               => ['name' => 'Nearby Care', 'bn' => 'কাছের হাসপাতাল ও ফার্মেসি', 'icon' => 'MapPin', 'order' => 7, 'roles' => ['Patient']],
        '/patient/records'              => ['name' => 'Reports & Backup', 'bn' => 'রিপোর্ট ও ব্যাকআপ', 'icon' => 'FileText', 'order' => 8, 'roles' => ['Patient']],
        '/patient/security'             => ['name' => 'Privacy Lock', 'bn' => 'গোপনীয়তা লক', 'icon' => 'Fingerprint', 'order' => 9, 'roles' => ['Patient']],
        '/vaccination-schedules'        => ['name' => 'Vaccination Timetable', 'bn' => 'টিকার সময়সূচি', 'icon' => 'Syringe', 'order' => 9, 'roles' => ['Admin']],
        '/admin/pateint/profile'        => ['name' => 'My Profile', 'bn' => 'আমার প্রোফাইল', 'icon' => 'UserRound', 'order' => 10, 'roles' => ['Patient']],
        '/pharmacy/prescriptions'       => ['name' => 'Prescription Orders', 'bn' => 'প্রেসক্রিপশন অর্ডার', 'icon' => 'ClipboardList', 'order' => 2, 'roles' => ['Pharmacy']],
        '/admin/inventory'              => ['name' => 'Inventory & Stock', 'bn' => 'ইনভেন্টরি ও স্টক', 'icon' => 'Boxes', 'order' => 9, 'roles' => ['Pharmacy']],
        '/pharmacy/stock-history'       => ['name' => 'Stock History', 'bn' => 'স্টকের ইতিহাস', 'icon' => 'History', 'order' => 10, 'roles' => ['Pharmacy']],
        '/pharmacy/suppliers'           => ['name' => 'Suppliers', 'bn' => 'সরবরাহকারী', 'icon' => 'Truck', 'order' => 11, 'roles' => ['Pharmacy']],
        '/pharmacy/profile'             => ['name' => 'Pharmacy Profile', 'bn' => 'ফার্মেসির প্রোফাইল', 'icon' => 'Store', 'order' => 12, 'roles' => ['Pharmacy']],
    ];

    public function run(): void
    {
        $roles = DB::table('roles')->where('guard_name', 'web')->pluck('id', 'name');

        foreach (['Doctor' => '/admin/doctors', 'Patient' => '/admin/patients'] as $role => $slug) {
            if (! $roles->has($role)) {
                continue;
            }

            $links = Menu::query()->where('slug', $slug)->whereNotNull('parent_id')->get();
            $groups = Menu::query()->whereKey($links->pluck('parent_id'))->get();
            $siblings = Menu::query()->whereIn('parent_id', $groups->modelKeys())->get();

            foreach ($links->concat($groups)->concat($siblings)->unique('id') as $menu) {
                $menu->roles()->detach($roles[$role]);
            }
        }

        // Patients now have their own vaccination page; the timetable is for staff.
        if ($roles->has('Patient')) {
            foreach (Menu::query()->where('slug', '/vaccination-schedules')->get() as $menu) {
                $menu->roles()->detach($roles['Patient']);

                if ($menu->name === 'Vaccinations') {
                    $menu->update(['name' => 'Vaccination Timetable']);
                    $menu->setTranslation('name', 'bn', 'টিকার সময়সূচি');
                }
            }
        }

        foreach (self::MENUS as $slug => $item) {
            // An existing link keeps the name, icon and place an admin gave it.
            $menu = Menu::query()->firstOrCreate(
                ['slug' => $slug, 'parent_id' => null],
                [
                    'name'        => $item['name'],
                    'menu_method' => 'get',
                    'menu_icon'   => $item['icon'],
                    'order_by'    => $item['order'],
                ],
            );

            if ($menu->wasRecentlyCreated) {
                $menu->setTranslation('name', 'bn', $item['bn']);
            }

            $menu->roles()->syncWithoutDetaching($roles->only($item['roles'])->values()->all());
        }
    }
}
