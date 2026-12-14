<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PatientRecordsMenuSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Adds the "Patient Records" sidebar link for admins and hospital accounts.
     */
    public function run(): void
    {
        $roleIds = DB::table('roles')
            ->whereIn('name', ['Admin', 'Hospital'])
            ->pluck('id');

        if ($roleIds->isEmpty()) {
            throw new \RuntimeException('The Admin and Hospital roles must exist before seeding the patient records menu.');
        }

        $menu = Menu::query()->updateOrCreate(
            ['slug' => '/admin/patient-records'],
            [
                'parent_id'   => null,
                'name'        => 'Patient Records',
                'menu_method' => 'get',
                'menu_icon'   => 'FolderHeart',
                'order_by'    => 8,
            ],
        );

        $menu->roles()->syncWithoutDetaching($roleIds->all());
    }
}
