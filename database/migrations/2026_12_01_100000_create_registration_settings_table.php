<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Single row: the current registration fee and bonus (admin-editable)
        Schema::create('registration_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('fee_enabled')->default(false); // OFF = free registration, no bonus
            $table->decimal('fee_amount', 8, 2)->default(500);
            $table->unsignedInteger('bonus_coins')->default(300);
            $table->unsignedInteger('bonus_minutes')->default(180);
            $table->timestamps();
        });

        DB::table('registration_settings')->insert(['created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_settings');
    }
};
