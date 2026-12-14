<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HospitalReportMenuSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Adds the "Hospital Reports" sidebar link for admins and hospital accounts.
     */
    public function run(): void
    {
        $roleIds = DB::table('roles')
            ->whereIn('name', ['Admin', 'Hospital'])
            ->pluck('id');

        if ($roleIds->isEmpty()) {
            throw new \RuntimeException('The Admin and Hospital roles must exist before seeding the hospital report menu.');
        }

        $menu = Menu::query()->updateOrCreate(
            ['slug' => '/admin/hospital-reports'],
            [
                'parent_id'   => null,
                'name'        => 'Hospital Reports',
                'menu_method' => 'get',
                'menu_icon'   => 'ChartColumn',
                'order_by'    => 10,
            ],
        );

        $menu->roles()->syncWithoutDetaching($roleIds->all());
    }
}
