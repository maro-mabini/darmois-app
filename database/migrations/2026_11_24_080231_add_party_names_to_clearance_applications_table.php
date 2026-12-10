<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One transfer can have more than one owner on either side: co-owners,
     * heirs, spouses. The full list lives in these two columns, while
     * `transferor_name` and `transferee_name` keep holding the first name so
     * the queue, the search and every heading keep reading one plain column.
     */
    public function up(): void
    {
        Schema::table('clearance_applications', function (Blueprint $table) {
            $table->json('transferors')->nullable()->after('transferee_name');
            $table->json('transferees')->nullable()->after('transferors');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clearance_applications', function (Blueprint $table) {
            $table->dropColumn(['transferors', 'transferees']);
        });
    }
};
