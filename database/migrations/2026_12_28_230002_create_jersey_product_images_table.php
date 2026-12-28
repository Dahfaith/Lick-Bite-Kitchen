<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jersey_product_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jersey_product_id')->constrained('jersey_products')->cascadeOnDelete();
            $table->string('image_path', 255);
            $table->string('alt_text', 180)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampsTz();

            $table->index(['jersey_product_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jersey_product_images');
    }
};
