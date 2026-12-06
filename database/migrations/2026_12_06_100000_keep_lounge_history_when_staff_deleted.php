<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Deleting a staff account used to delete every session they timed in and every time
// purchase they sold (ON DELETE CASCADE). Now the history stays and the "who" becomes
// empty instead. Also records who timed each session out.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lounge_sessions', function (Blueprint $table) {
            $table->dropForeign(['checked_in_by']);
        });
        DB::statement('ALTER TABLE lounge_sessions MODIFY checked_in_by BIGINT UNSIGNED NULL');
        Schema::table('lounge_sessions', function (Blueprint $table) {
            $table->foreign('checked_in_by')->references('id')->on('users')->nullOnDelete();
            $table->foreignId('checked_out_by')->nullable()->after('checked_out_at')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('consumable_purchases', function (Blueprint $table) {
            $table->dropForeign(['purchased_by']);
        });
        DB::statement('ALTER TABLE consumable_purchases MODIFY purchased_by BIGINT UNSIGNED NULL');
        Schema::table('consumable_purchases', function (Blueprint $table) {
            $table->foreign('purchased_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // The old columns can't hold an empty "who": refuse instead of losing rows
        $empty = DB::table('lounge_sessions')->whereNull('checked_in_by')->count()
            + DB::table('consumable_purchases')->whereNull('purchased_by')->count();
        if ($empty > 0) {
            throw new RuntimeException("{$empty} rows have no checked_in_by / purchased_by (their staff account was deleted). Fill them in before rolling back.");
        }

        Schema::table('lounge_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_out_by');
            $table->dropForeign(['checked_in_by']);
        });
        DB::statement('ALTER TABLE lounge_sessions MODIFY checked_in_by BIGINT UNSIGNED NOT NULL');
        Schema::table('lounge_sessions', function (Blueprint $table) {
            $table->foreign('checked_in_by')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('consumable_purchases', function (Blueprint $table) {
            $table->dropForeign(['purchased_by']);
        });
        DB::statement('ALTER TABLE consumable_purchases MODIFY purchased_by BIGINT UNSIGNED NOT NULL');
        Schema::table('consumable_purchases', function (Blueprint $table) {
            $table->foreign('purchased_by')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
