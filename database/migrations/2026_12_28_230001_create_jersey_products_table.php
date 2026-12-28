<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jersey_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('jersey_categories')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('slug', 180)->unique();
            $table->string('team_or_club', 120)->nullable();
            $table->string('season', 32)->nullable();
            $table->text('description')->nullable();
            $table->decimal('base_price', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['category_id', 'is_active']);
            $table->index('is_featured');
            $table->index('team_or_club');
        });

        DB::statement('ALTER TABLE jersey_products ADD CONSTRAINT jersey_products_base_price_non_negative CHECK (base_price >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('jersey_products');
    }
};
