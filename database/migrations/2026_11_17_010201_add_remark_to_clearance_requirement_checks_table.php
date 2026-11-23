<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A note against one paper: what the client said, what is still missing, or
     * why the paper was set aside. It hangs on the check row, which also exists
     * for a paper that has not arrived yet, so a note can be kept before the
     * paper is in.
     */
    public function up(): void
    {
        Schema::table('clearance_requirement_checks', function (Blueprint $table) {
            $table->text('remark')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clearance_requirement_checks', function (Blueprint $table) {
            $table->dropColumn('remark');
        });
    }
};
