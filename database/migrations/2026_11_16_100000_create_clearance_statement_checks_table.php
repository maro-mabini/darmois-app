<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One mark per statement inside a composite affidavit, so the statements
     * bundled into one notarized paper can be tracked individually. The parent
     * paper keeps its own row in clearance_requirement_checks.
     */
    public function up(): void
    {
        Schema::create('clearance_statement_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clearance_application_id')->constrained()->cascadeOnDelete();
            $table->string('statement');
            $table->string('status');
            $table->timestamps();

            // One row per statement per application: pressing the other box
            // updates the row rather than adding a duplicate.
            $table->unique(['clearance_application_id', 'statement']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clearance_statement_checks');
    }
};
