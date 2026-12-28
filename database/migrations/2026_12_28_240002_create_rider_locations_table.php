<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rider_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rider_id')->constrained('riders')->cascadeOnDelete();
            $table->foreignId('rider_assignment_id')->constrained('rider_assignments')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->float('accuracy_meters')->nullable();
            $table->float('heading')->nullable();
            $table->timestampTz('recorded_at');
            $table->timestampTz('created_at');

            $table->index(['rider_assignment_id', 'recorded_at']);
            $table->index(['rider_id', 'recorded_at']);
        });

        DB::statement(
            'ALTER TABLE rider_locations ADD CONSTRAINT rider_locations_coords_valid CHECK (latitude >= -90 AND latitude <= 90 AND longitude >= -180 AND longitude <= 180)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_locations');
    }
};
