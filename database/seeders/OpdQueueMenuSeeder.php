<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OpdQueueMenuSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Adds the "OPD Queue" sidebar link for admins and hospital accounts.
     */
    public function run(): void
    {
        $roleIds = DB::table('roles')
            ->whereIn('name', ['Admin', 'Hospital'])
            ->pluck('id');

        if ($roleIds->isEmpty()) {
            throw new \RuntimeException('The Admin and Hospital roles must exist before seeding the OPD queue menu.');
        }

        $menu = Menu::query()->updateOrCreate(
            ['slug' => '/admin/opd-queue'],
            [
                'parent_id'   => null,
                'name'        => 'OPD Queue',
                'menu_method' => 'get',
                'menu_icon'   => 'ListOrdered',
                'order_by'    => 9,
            ],
        );

        $menu->roles()->syncWithoutDetaching($roleIds->all());
    }
}
