<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE purchases MODIFY status ENUM('pending','completed','rejected','cancelled') NOT NULL DEFAULT 'pending'");

        Schema::table('purchases', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('rejection_reason');
        });
    }

    public function down(): void
    {
        // Cancelled orders were refunded, so "rejected" is the closest old status
        DB::table('purchases')->where('status', 'cancelled')->update(['status' => 'rejected']);

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('cancelled_at');
        });

        DB::statement("ALTER TABLE purchases MODIFY status ENUM('pending','completed','rejected') NOT NULL DEFAULT 'pending'");
    }
};
