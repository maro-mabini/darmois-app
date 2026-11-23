<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('clearance_requirement_checks', function (Blueprint $table) {
            $table->id();
            // The enum value, not its label: the list of requirements lives in
            // the code, so only the ticks belong in the database.
            $table->string('requirement')->unique();
            $table->boolean('is_present')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clearance_requirement_checks');
    }
};
