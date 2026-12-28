<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['business_id', 'branch_id', 'placed_at'], 'orders_business_branch_placed_idx');
            $table->index(['business_id', 'branch_id', 'payment_status'], 'orders_business_branch_pay_idx');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['status', 'created_at'], 'payments_status_created_idx');
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->index(['branch_id', 'reservation_date', 'status'], 'reservations_branch_date_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_business_branch_placed_idx');
            $table->dropIndex('orders_business_branch_pay_idx');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_status_created_idx');
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropIndex('reservations_branch_date_status_idx');
        });
    }
};
