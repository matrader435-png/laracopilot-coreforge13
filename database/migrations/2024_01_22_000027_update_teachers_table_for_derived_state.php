<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Update Teachers Table - Derived State Only
     * 
     * PURPOSE: Mark current_* fields as DERIVED, not authoritative
     * 
     * CRITICAL RULE:
     * - current_school_id, current_designation, current_bps are READ-OPTIMIZED SNAPSHOTS
     * - Source of truth = Ledger tables (posting_history, designation_history)
     * - Updated ONLY via ledger inserts, never directly
     */
    public function up()
    {
        Schema::table('teachers', function (Blueprint $table) {
            // Add comments to mark fields as DERIVED
            // (Cannot modify existing columns' comments without recreating, so this is documentation)
        });

        // Add database comments for clarity
        DB::statement("
            COMMENT ON COLUMN teachers.current_school_id IS 'DERIVED SNAPSHOT: Updated only via teacher_school_posting_history inserts. Not authoritative source.'
        ");

        DB::statement("
            COMMENT ON COLUMN teachers.current_designation IS 'DERIVED SNAPSHOT: Updated only via teacher_designation_history inserts. Not authoritative source.'
        ");

        DB::statement("
            COMMENT ON COLUMN teachers.current_cadre IS 'DERIVED SNAPSHOT: Updated only via teacher_designation_history inserts. Not authoritative source.'
        ");

        DB::statement("
            COMMENT ON COLUMN teachers.current_bps IS 'DERIVED SNAPSHOT: Updated only via teacher_designation_history inserts. Not authoritative source.'
        ");

        DB::statement("
            COMMENT ON COLUMN teachers.employment_status IS 'DERIVED SNAPSHOT: Updated only via teacher_service_history inserts. Not authoritative source.'
        ");

        // Add validation note
        DB::statement("
            COMMENT ON TABLE teachers IS 'Professional identity with DERIVED current state. Source of truth: Ledger tables (service_history, designation_history, posting_history). Never update current_* fields directly.'
        ");
    }

    public function down()
    {
        // Comments cannot be easily removed, but this is non-destructive
    }
};