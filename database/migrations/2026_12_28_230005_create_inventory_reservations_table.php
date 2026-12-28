<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_inventory_id')->constrained('branch_inventories')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('reservation_type', 32);
            $table->integer('quantity');
            $table->string('status', 24)->default('active');
            $table->timestampTz('expires_at');
            $table->timestampTz('escalated_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->index('order_id');
            $table->index('branch_inventory_id');
        });

        DB::statement('ALTER TABLE inventory_reservations ADD CONSTRAINT inventory_reservations_qty_positive CHECK (quantity > 0)');
        DB::statement("CREATE INDEX inventory_reservations_active_expiry_idx ON inventory_reservations (reservation_type, expires_at) WHERE status = 'active'");
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservations');
    }
};
