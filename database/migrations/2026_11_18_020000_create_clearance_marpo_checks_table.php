<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The statements ticked on LTC Form No. 2 (the MARPO certification).
     *
     * A tick is the row itself, as on the deed instruments: an unticked
     * statement has no row, so the paper cannot claim a statement was marked
     * when it was not. The certification is issued by the office rather than
     * received from the client, so it lives in its own table with no parent
     * requirement row.
     */
    public function up(): void
    {
        Schema::create('clearance_marpo_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clearance_application_id')->constrained()->cascadeOnDelete();
            $table->string('item');
            $table->timestamps();

            // One row per statement per application, so ticking the same box
            // twice is a no-op rather than a duplicate.
            $table->unique(['clearance_application_id', 'item']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clearance_marpo_checks');
    }
};
