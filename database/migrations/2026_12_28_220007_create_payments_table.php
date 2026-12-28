<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('provider', 32);
            $table->string('reference', 80)->unique();
            $table->string('provider_reference', 120)->nullable();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('NGN');
            $table->string('status', 24)->default('pending');
            $table->jsonb('gateway_response')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('webhook_received_at')->nullable();
            $table->timestampsTz();

            $table->index(['order_id', 'status']);
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_non_negative CHECK (amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
