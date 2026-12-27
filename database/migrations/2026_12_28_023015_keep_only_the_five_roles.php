<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ROLES = ['Admin', 'Doctor', 'Patient', 'Pharmacy', 'Hospital'];

    /**
     * Sub-admins, moderators, support agents, receptionists and nurses are no longer roles.
     */
    public function up(): void
    {
        $extra = DB::table('roles')->whereNotIn('name', self::ROLES)->pluck('name', 'id');
        $used = DB::table('model_has_roles')->whereIn('role_id', $extra->keys())->pluck('role_id')->unique();

        // Which of the five roles these people get is for an administrator to decide.
        if ($used->isNotEmpty()) {
            throw new RuntimeException('Some accounts still have these roles: '.$extra->only($used)->implode(', '));
        }

        if (Schema::hasTable('hospital_staff') && DB::table('hospital_staff')->exists()) {
            throw new RuntimeException('Hospital team members are still recorded.');
        }

        DB::transaction(function () use ($extra): void {
            DB::table('menu_role')->whereIn('role_id', $extra->keys())->delete();
            DB::table('role_has_permissions')->whereIn('role_id', $extra->keys())->delete();
            DB::table('roles')->whereIn('id', $extra->keys())->delete();

            $menus = DB::table('menus')->where('slug', '/admin/hospital-team')->pluck('id');
            DB::table('menu_role')->whereIn('menu_id', $menus)->delete();
            DB::table('translations')->where('translatable_type', 'App\\Models\\Menu')->whereIn('translatable_id', $menus)->delete();
            DB::table('menus')->whereIn('id', $menus)->delete();
        });

        Schema::dropIfExists('hospital_staff');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The roles had no accounts, so there is nothing to bring back. */
    public function down(): void {}
};
