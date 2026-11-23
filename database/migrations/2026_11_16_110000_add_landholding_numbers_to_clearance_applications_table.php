<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The numbers that identify the parcel on the tax roll and on the survey
     * plan. They carry through to LTC Form No. 2, so they are captured when
     * the application is first entered rather than looked up later.
     */
    public function up(): void
    {
        Schema::table('clearance_applications', function (Blueprint $table) {
            $table->string('tax_declaration_number')->nullable()->after('title_number');
            $table->string('survey_number')->nullable()->after('tax_declaration_number');
            $table->string('lot_number')->nullable()->after('survey_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clearance_applications', function (Blueprint $table) {
            $table->dropColumn(['tax_declaration_number', 'survey_number', 'lot_number']);
        });
    }
};
