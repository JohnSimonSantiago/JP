<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per signup made while the fee was ON
        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            // Approved rows are kept when the account is deleted, so paid fees stay in the reports
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('username');

            // Frozen at signup
            $table->decimal('fee_amount', 8, 2);
            $table->unsignedInteger('bonus_coins');
            $table->unsignedInteger('bonus_minutes');

            $table->enum('status', ['pending', 'approved'])->default('pending');
            $table->boolean('fee_waived')->default(false); // let in free: no revenue, no bonus

            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'approved_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registrations');
    }
};
