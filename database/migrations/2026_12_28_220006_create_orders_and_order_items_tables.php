<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guest_tracking_token', 64)->unique();
            $table->string('customer_name', 120);
            $table->string('customer_email', 150);
            $table->string('customer_phone', 32);
            $table->string('fulfillment_method', 24);
            $table->foreignId('delivery_zone_id')->nullable()->constrained('delivery_zones')->nullOnDelete();
            $table->jsonb('delivery_address_snapshot')->nullable();
            $table->text('delivery_instructions')->nullable();
            $table->string('status', 32)->default('pending');
            $table->string('payment_method', 32);
            $table->string('payment_status', 24)->default('unpaid');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->timestampTz('placed_at');
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestampsTz();

            $table->index(['business_id', 'branch_id', 'status', 'created_at']);
            $table->index(['user_id', 'business_id']);
            $table->index('delivery_zone_id');
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_non_negative CHECK (subtotal >= 0 AND delivery_fee >= 0 AND total >= 0)');

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('itemable_type', 120);
            $table->unsignedBigInteger('itemable_id');
            $table->string('item_name_snapshot', 180);
            $table->jsonb('variation_snapshot')->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->string('special_instructions', 255)->nullable();
            $table->timestampsTz();

            $table->index('order_id');
            $table->index(['itemable_type', 'itemable_id']);
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_positive_qty CHECK (quantity > 0 AND unit_price >= 0 AND line_total >= 0)');

        Schema::create('order_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestampTz('created_at');

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
