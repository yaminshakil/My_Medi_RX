<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Accounts registered in the phone app were given the "api" copy of their role, which has no
     * website menu or permissions. Move them to the "web" role every other account uses.
     */
    public function up(): void
    {
        $webRoles = DB::table('roles')->where('guard_name', 'web')->pluck('id', 'name');

        foreach (DB::table('roles')->where('guard_name', 'api')->get(['id', 'name']) as $apiRole) {
            $webRoleId = $webRoles[$apiRole->name] ?? null;

            if ($webRoleId === null) {
                continue;
            }

            foreach (DB::table('model_has_roles')->where('role_id', $apiRole->id)->get() as $assigned) {
                DB::table('model_has_roles')->insertOrIgnore(['role_id' => $webRoleId] + (array) $assigned);
            }

            DB::table('model_has_roles')->where('role_id', $apiRole->id)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Nothing to undo: the website role works in the app as well.
     */
    public function down(): void {}
};
