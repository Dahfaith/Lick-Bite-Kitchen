<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('business_id')->nullable()->constrained('businesses')->cascadeOnDelete();
            $table->timestampsTz();

            $table->index('user_id');
            $table->index('branch_id');
            $table->index('business_id');
        });

        DB::statement(
            'CREATE UNIQUE INDEX branch_user_unique_with_business ON branch_user (user_id, branch_id, business_id) WHERE business_id IS NOT NULL'
        );
        DB::statement(
            'CREATE UNIQUE INDEX branch_user_unique_all_businesses ON branch_user (user_id, branch_id) WHERE business_id IS NULL'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
    }
};
