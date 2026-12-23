<?php

/*
|--------------------------------------------------------------------------
| Staff permissions
|--------------------------------------------------------------------------
|
| What an administrator may hand to a sub-admin, moderator or support agent.
| Everything else in the admin panel stays with the Admin role.
|
*/

return [
    'permissions' => [
        'staff.users.view'            => ['en' => 'See user accounts', 'bn' => 'ব্যবহারকারীর অ্যাকাউন্ট দেখা', 'menu' => '/admin/users', 'icon' => 'Users'],
        'staff.users.manage'          => ['en' => 'Edit and delete ordinary accounts', 'bn' => 'সাধারণ অ্যাকাউন্ট সম্পাদনা ও মুছে ফেলা', 'menu' => '/admin/users', 'icon' => 'Users'],
        'staff.users.suspend'         => ['en' => 'Suspend and reactivate accounts', 'bn' => 'অ্যাকাউন্ট স্থগিত ও চালু করা', 'menu' => null, 'icon' => null],
        'staff.doctors.verify'        => ['en' => 'Approve or reject doctors', 'bn' => 'ডাক্তার অনুমোদন বা বাতিল করা', 'menu' => '/admin/doctor-verifications', 'icon' => 'BadgeCheck'],
        'staff.doctors.view'          => ['en' => 'See the doctor directory', 'bn' => 'ডাক্তারদের তালিকা দেখা', 'menu' => '/admin/doctors', 'icon' => 'Stethoscope'],
        'staff.patients.view'         => ['en' => 'See patient profiles and medical records', 'bn' => 'রোগীর প্রোফাইল ও চিকিৎসার তথ্য দেখা', 'menu' => '/admin/patients', 'icon' => 'Users'],
        'staff.facilities.verify'     => ['en' => 'Approve or reject hospitals and pharmacies', 'bn' => 'হাসপাতাল ও ফার্মেসি অনুমোদন বা বাতিল করা', 'menu' => '/admin/pharmacies', 'icon' => 'Pill'],
        'staff.prescriptions.monitor' => ['en' => 'Monitor prescriptions', 'bn' => 'প্রেসক্রিপশন পর্যবেক্ষণ করা', 'menu' => '/admin/prescription-monitor', 'icon' => 'ShieldAlert'],
        'staff.announcements.manage'  => ['en' => 'Send announcements and notifications', 'bn' => 'ঘোষণা ও নোটিফিকেশন পাঠানো', 'menu' => '/admin/announcements', 'icon' => 'Megaphone'],
        'staff.knowledge.manage'      => ['en' => 'Edit the chatbot knowledge base', 'bn' => 'চ্যাটবটের তথ্যভান্ডার সম্পাদনা', 'menu' => '/admin/chatbot-knowledge', 'icon' => 'Bot'],
        'staff.reviews.manage'        => ['en' => 'Moderate reviews', 'bn' => 'রিভিউ নিয়ন্ত্রণ করা', 'menu' => '/admin/reviews', 'icon' => 'Star'],
        'staff.analytics.view'        => ['en' => 'See platform analytics', 'bn' => 'প্ল্যাটফর্মের পরিসংখ্যান দেখা', 'menu' => '/admin/analytics', 'icon' => 'ChartColumn'],
        'staff.reports.export'        => ['en' => 'Download PDF and CSV reports', 'bn' => 'PDF ও CSV রিপোর্ট ডাউনলোড', 'menu' => '/admin/platform-reports', 'icon' => 'FileDown'],
        'staff.logs.view'             => ['en' => 'See system logs', 'bn' => 'সিস্টেম লগ দেখা', 'menu' => '/admin/system-logs', 'icon' => 'ScrollText'],
        'staff.settings.manage'       => ['en' => 'Change the site name, logo, colours and search settings', 'bn' => 'সাইটের নাম, লোগো, রং ও সার্চ সেটিংস বদলানো', 'menu' => '/admin/settings/system', 'icon' => 'Settings'],
        'staff.maintenance.manage'    => ['en' => 'Turn maintenance mode on and off', 'bn' => 'রক্ষণাবেক্ষণ মোড চালু ও বন্ধ করা', 'menu' => '/admin/maintenance', 'icon' => 'Wrench'],
    ],

    // Older admin pages, guarded by role, that a permission above also opens.
    'routes' => [
        'users.index'                           => ['staff.users.view', 'staff.users.manage'],
        'users.show'                            => ['staff.users.view', 'staff.users.manage'],
        'users.edit'                            => 'staff.users.manage',
        'users.update'                          => 'staff.users.manage',
        'users.destroy'                         => 'staff.users.manage',
        'doctors.index'                         => 'staff.doctors.view',
        'doctors.show'                          => 'staff.doctors.view',
        'patients.index'                        => 'staff.patients.view',
        'patients.show'                         => 'staff.patients.view',
        'patients.clinical-summary'             => 'staff.patients.view',
        'patients.adherence.*'                  => 'staff.patients.view',
        'admin.pharmacies.index'                => 'staff.facilities.verify',
        'admin.pharmacies.show'                 => 'staff.facilities.verify',
        'admin.pharmacies.status'               => 'staff.facilities.verify',
        'admin.pharmacies.licenses.document'    => 'staff.facilities.verify',
        'admin.pharmacies.licenses.review'      => 'staff.facilities.verify',
        'admin.pharmacies.pharmacists.document' => 'staff.facilities.verify',
        'admin.pharmacies.pharmacists.review'   => 'staff.facilities.verify',
        'hospital.index'                        => 'staff.facilities.verify',
        'admin.reviews.*'                       => 'staff.reviews.manage',
    ],

    // Ready-made roles; an administrator can change what they may do.
    'roles' => [
        'Sub Admin'     => ['staff.users.view', 'staff.users.suspend', 'staff.doctors.verify', 'staff.facilities.verify', 'staff.prescriptions.monitor', 'staff.announcements.manage', 'staff.knowledge.manage', 'staff.reviews.manage', 'staff.analytics.view', 'staff.reports.export', 'staff.logs.view'],
        'Moderator'     => ['staff.users.view', 'staff.doctors.verify', 'staff.reviews.manage', 'staff.announcements.manage'],
        'Support Agent' => ['staff.users.view'],
    ],

    // Roles the site depends on: they cannot be renamed or deleted.
    'core_roles' => ['Admin', 'Doctor', 'Patient', 'Pharmacy', 'Hospital', 'Assistant'],

    // Extra admin pages in the side menu that belong to no staff permission.
    'hospital_menu' => '/admin/hospitals',
];
