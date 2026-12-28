<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_branch', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('reservation_capacity')->nullable();
            $table->unsignedSmallInteger('reservation_slot_minutes')->nullable();
            $table->jsonb('operating_hours_override')->nullable();
            $table->jsonb('settings')->nullable();
            $table->timestampsTz();

            $table->unique(['business_id', 'branch_id'], 'business_branch_unique');
            $table->index('branch_id');
            $table->index(['business_id', 'is_active']);
        });

        DB::statement(
            'ALTER TABLE business_branch ADD CONSTRAINT business_branch_capacity_positive CHECK (reservation_capacity IS NULL OR reservation_capacity > 0)'
        );
        DB::statement(
            'ALTER TABLE business_branch ADD CONSTRAINT business_branch_slot_positive CHECK (reservation_slot_minutes IS NULL OR reservation_slot_minutes > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('business_branch');
    }
};
