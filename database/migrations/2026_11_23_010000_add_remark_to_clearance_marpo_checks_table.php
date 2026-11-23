<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The basis the office notes under a statement ticked on LTC Form No. 2,
     * so the certification records why each box was marked.
     */
    public function up(): void
    {
        Schema::table('clearance_marpo_checks', function (Blueprint $table) {
            $table->text('remark')->nullable()->after('item');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clearance_marpo_checks', function (Blueprint $table) {
            $table->dropColumn('remark');
        });
    }
};
