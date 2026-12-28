<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('vehicle_type', 60)->default('Motorcycle');
            $table->string('plate_number', 32)->nullable();
            $table->string('phone', 32);
            $table->boolean('is_available')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->index(['branch_id', 'is_active', 'is_available']);
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riders');
    }
};
