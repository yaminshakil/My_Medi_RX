<?php

use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Menu::query()->where('slug', '/admin/settings/devices')->get() as $menu) {
            $menu->roles()->detach();
            $menu->translations()->delete();
            $menu->delete();
        }

        Menu::query()->where('slug', '/patient/security')->where('menu_icon', 'Fingerprint')->update(['menu_icon' => 'Lock']);

        Schema::dropIfExists('passkeys');
    }

    /** The added devices themselves cannot come back; the menu link returns with its seeder. */
    public function down(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('credential_id', 512)->unique();
            $table->text('public_key');
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->string('device_name')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }
};
