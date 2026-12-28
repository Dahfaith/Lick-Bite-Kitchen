<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->string('tagline', 255)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->boolean('allow_paystack')->default(true);
            $table->boolean('allow_pay_on_delivery')->default(false);
            $table->boolean('allow_pay_on_pickup')->default(false);
            $table->unsignedSmallInteger('offline_confirmation_deadline_hours')->nullable();
            $table->jsonb('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        DB::statement(
            'ALTER TABLE businesses ADD CONSTRAINT businesses_offline_deadline_positive CHECK (offline_confirmation_deadline_hours IS NULL OR offline_confirmation_deadline_hours > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};
