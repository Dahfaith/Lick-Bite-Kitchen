<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_inventories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('jersey_variation_id')->constrained('jersey_variations')->cascadeOnDelete();
            $table->integer('quantity')->default(0);
            $table->integer('reserved_quantity')->default(0);
            $table->integer('low_stock_threshold')->default(5);
            $table->timestampsTz();

            $table->unique(['branch_id', 'jersey_variation_id'], 'branch_inventories_branch_variation_unique');
            $table->index('jersey_variation_id');
        });

        DB::statement('ALTER TABLE branch_inventories ADD CONSTRAINT branch_inventories_stock_valid CHECK (quantity >= 0 AND reserved_quantity >= 0 AND reserved_quantity <= quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_inventories');
    }
};
