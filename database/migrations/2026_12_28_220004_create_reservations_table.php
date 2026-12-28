<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name', 120);
            $table->string('customer_phone', 32);
            $table->string('customer_email', 150)->nullable();
            $table->date('reservation_date');
            $table->time('reservation_time');
            $table->unsignedSmallInteger('guest_count');
            $table->boolean('is_walk_in')->default(false);
            $table->string('status', 32)->default('pending');
            $table->text('special_requests')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->index(['branch_id', 'reservation_date', 'status']);
            $table->index('user_id');
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_guest_count_positive CHECK (guest_count > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
