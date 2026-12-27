<?php

use Database\Seeders\MenuBanglaSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new MenuBanglaSeeder)->run();
    }

    /** Names an administrator typed look the same, so none are taken away. */
    public function down(): void {}
};
