<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * create_costs_table made a required public_service_obligation column that nothing ever
 * filled (a cost's amount is in `value`), so adding a cost failed on a fresh database.
 * Production's table no longer has it, so the drop only runs where the column exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('costs', 'public_service_obligation')) {
            return;
        }

        Schema::table('costs', function (Blueprint $table) {
            $table->dropColumn('public_service_obligation');
        });
    }

    /**
     * Nothing to restore: the column was never used.
     */
    public function down(): void {}
};
