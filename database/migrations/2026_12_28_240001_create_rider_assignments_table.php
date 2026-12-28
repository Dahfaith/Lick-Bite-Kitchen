<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rider_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('rider_id')->constrained('riders')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('assigned');
            $table->timestampTz('assigned_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('picked_up_at')->nullable();
            $table->timestampTz('in_transit_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->string('last_notified_status', 24)->nullable();
            $table->timestampsTz();

            $table->index(['rider_id', 'status']);
            $table->index(['order_id', 'status']);
        });

        DB::statement(
            "CREATE UNIQUE INDEX rider_assignments_one_active_per_order ON rider_assignments (order_id) WHERE status IN ('assigned', 'accepted', 'picked_up', 'in_transit')"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_assignments');
    }
};
