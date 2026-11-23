<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where the parcel sits. LTC Form No. 2 reads "more or less and located at
     * ______", which none of the numbers captured so far answers, so the
     * barangay or address is kept on the application itself.
     */
    public function up(): void
    {
        Schema::table('clearance_applications', function (Blueprint $table) {
            $table->string('location')->nullable()->after('lot_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clearance_applications', function (Blueprint $table) {
            $table->dropColumn('location');
        });
    }
};
