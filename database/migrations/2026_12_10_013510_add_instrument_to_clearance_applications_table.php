<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The instrument the transfer is carried out with -- a deed of sale, a
     * donation, an extrajudicial settlement of the estate, and so on. It is
     * chosen when the application is opened because it decides who has to be
     * named on each side: a settlement or a self-adjudication names no
     * transferor, and a self-adjudication names exactly one transferee.
     *
     * The values are the instrument cases of App\Enums\ClearanceStatement, so
     * the same vocabulary drives this field and the deed checklist.
     */
    public function up(): void
    {
        Schema::table('clearance_applications', function (Blueprint $table) {
            $table->string('instrument')->nullable()->after('transferees');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clearance_applications', function (Blueprint $table) {
            $table->dropColumn('instrument');
        });
    }
};
