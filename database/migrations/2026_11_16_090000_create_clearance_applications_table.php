<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An LTC is filed for one transfer of one parcel, so the checklist belongs
     * to an application rather than to the page. The first version stored one
     * global checklist, which had no application to hang it on; it never held
     * anything but trial ticks, so it is replaced rather than migrated.
     */
    public function up(): void
    {
        Schema::dropIfExists('clearance_requirement_checks');

        Schema::create('clearance_applications', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('transferor_name');
            $table->string('transferee_name');
            $table->string('title_number')->nullable();
            $table->decimal('area_hectares', 8, 4);
            $table->boolean('is_carp_covered')->default(false);
            $table->string('stage')->default('receiving');
            $table->date('filed_on');
            $table->date('certified_on')->nullable();
            $table->timestamps();
        });

        Schema::create('clearance_requirement_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clearance_application_id')->constrained()->cascadeOnDelete();
            $table->string('requirement');
            $table->string('status');
            $table->date('received_on')->nullable();
            $table->date('issued_on')->nullable();
            $table->timestamps();

            // One row per paper per application: a second tick updates the row
            // rather than adding a duplicate the checklist would render twice.
            $table->unique(['clearance_application_id', 'requirement']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clearance_requirement_checks');
        Schema::dropIfExists('clearance_applications');

        // Restore the shape this migration replaced, so rolling back leaves the
        // database as the previous migration expects to find it.
        Schema::create('clearance_requirement_checks', function (Blueprint $table) {
            $table->id();
            $table->string('requirement')->unique();
            $table->boolean('is_present')->default(false);
            $table->timestamps();
        });
    }
};
