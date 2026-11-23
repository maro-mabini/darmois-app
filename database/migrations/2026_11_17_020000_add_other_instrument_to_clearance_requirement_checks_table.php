<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The instrument the client presented when it is not one of the listed
     * deeds. It hangs on the check row, which also exists for a paper that has
     * not arrived yet, so the name can be typed before the paper is in.
     */
    public function up(): void
    {
        Schema::table('clearance_requirement_checks', function (Blueprint $table) {
            $table->string('other_instrument')->nullable()->after('remark');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clearance_requirement_checks', function (Blueprint $table) {
            $table->dropColumn('other_instrument');
        });
    }
};
