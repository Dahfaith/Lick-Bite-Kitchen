<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jersey_variations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jersey_product_id')->constrained('jersey_products')->cascadeOnDelete();
            $table->string('sku', 80)->unique();
            $table->string('size', 32);
            $table->string('edition', 60)->nullable();
            $table->string('color', 60)->nullable();
            $table->decimal('price_override', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['jersey_product_id', 'is_active']);
        });

        DB::statement('ALTER TABLE jersey_variations ADD CONSTRAINT jersey_variations_price_override_non_negative CHECK (price_override IS NULL OR price_override >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('jersey_variations');
    }
};
