<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('label', 60);
            $table->string('recipient_name', 120);
            $table->string('phone', 32);
            $table->string('address_line', 255);
            $table->string('landmark', 255)->nullable();
            $table->string('city', 100);
            $table->string('state', 100)->default('Osun');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();

            $table->index('user_id');
            $table->index('branch_id');
        });

        DB::statement(
            'CREATE UNIQUE INDEX customer_addresses_one_default_per_user ON customer_addresses (user_id) WHERE is_default = true'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
    }
};
