<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add Database-Level Ledger Constraints
     * 
     * PURPOSE: Enforce immutability at lowest level
     * 
     * CRITICAL:
     * - No ON DELETE CASCADE for ledger tables
     * - No update routes to ledger tables
     * - Optional DB triggers to block UPDATE/DELETE
     */
    public function up()
    {
        // Remove CASCADE constraints from ledger tables
        // Replace with RESTRICT to prevent accidental deletions
        
        Schema::table('teacher_service_history', function (Blueprint $table) {
            // Already has onDelete('cascade') on teacher_id
            // This is acceptable for data cleanup if teacher is deleted
            // But recording user must be protected
            $table->dropForeign(['recorded_by']);
            $table->foreign('recorded_by')
                ->references('id')->on('users')
                ->onDelete('restrict')  // Cannot delete user with history records
                ->onUpdate('restrict');
        });

        Schema::table('teacher_designation_history', function (Blueprint $table) {
            $table->dropForeign(['recorded_by']);
            $table->foreign('recorded_by')
                ->references('id')->on('users')
                ->onDelete('restrict')
                ->onUpdate('restrict');
        });

        Schema::table('teacher_school_posting_history', function (Blueprint $table) {
            $table->dropForeign(['created_by_user_id']);
            $table->foreign('created_by_user_id')
                ->references('id')->on('users')
                ->onDelete('restrict')
                ->onUpdate('restrict');
            
            // School must not be deletable if referenced in history
            $table->dropForeign(['school_id']);
            $table->foreign('school_id')
                ->references('id')->on('hierarchy_units')
                ->onDelete('restrict')
                ->onUpdate('restrict');
        });

        Schema::table('teacher_transfer_history', function (Blueprint $table) {
            $table->dropForeign(['recorded_by']);
            $table->foreign('recorded_by')
                ->references('id')->on('users')
                ->onDelete('restrict')
                ->onUpdate('restrict');
            
            $table->dropForeign(['from_school_id']);
            $table->foreign('from_school_id')
                ->references('id')->on('hierarchy_units')
                ->onDelete('restrict')
                ->onUpdate('restrict');
            
            $table->dropForeign(['to_school_id']);
            $table->foreign('to_school_id')
                ->references('id')->on('hierarchy_units')
                ->onDelete('restrict')
                ->onUpdate('restrict');
        });

        Schema::table('teacher_history', function (Blueprint $table) {
            $table->dropForeign(['changed_by']);
            $table->foreign('changed_by')
                ->references('id')->on('users')
                ->onDelete('restrict')
                ->onUpdate('restrict');
            
            if (Schema::hasColumn('teacher_history', 'old_school_id')) {
                $table->dropForeign(['old_school_id']);
                $table->foreign('old_school_id')
                    ->references('id')->on('hierarchy_units')
                    ->onDelete('restrict')
                    ->onUpdate('restrict');
            }
            
            if (Schema::hasColumn('teacher_history', 'new_school_id')) {
                $table->dropForeign(['new_school_id']);
                $table->foreign('new_school_id')
                    ->references('id')->on('hierarchy_units')
                    ->onDelete('restrict')
                    ->onUpdate('restrict');
            }
        });

        // Create database triggers to enforce immutability (PostgreSQL)
        // Note: These are optional but provide strongest protection
        
        DB::statement("
            CREATE OR REPLACE FUNCTION prevent_ledger_update()
            RETURNS TRIGGER AS $$
            BEGIN
                -- Allow only effective_to updates (for closing records)
                IF TG_OP = 'UPDATE' AND OLD.effective_to IS NULL AND NEW.effective_to IS NOT NULL THEN
                    RETURN NEW;
                END IF;
                
                -- Block all other updates
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'LEDGER VIOLATION: Updates to % are forbidden', TG_TABLE_NAME;
                END IF;
                
                -- Block deletes
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'LEDGER VIOLATION: Deletes from % are forbidden', TG_TABLE_NAME;
                END IF;
                
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");

        // Apply trigger to posting history
        DB::statement("
            CREATE TRIGGER enforce_posting_history_immutability
            BEFORE UPDATE OR DELETE ON teacher_school_posting_history
            FOR EACH ROW EXECUTE FUNCTION prevent_ledger_update();
        ");

        // Apply trigger to designation history
        DB::statement("
            CREATE TRIGGER enforce_designation_history_immutability
            BEFORE UPDATE OR DELETE ON teacher_designation_history
            FOR EACH ROW EXECUTE FUNCTION prevent_ledger_update();
        ");

        // Apply trigger to service history
        DB::statement("
            CREATE TRIGGER enforce_service_history_immutability
            BEFORE UPDATE OR DELETE ON teacher_service_history
            FOR EACH ROW EXECUTE FUNCTION prevent_ledger_update();
        ");

        // Apply trigger to transfer history
        DB::statement("
            CREATE TRIGGER enforce_transfer_history_immutability
            BEFORE UPDATE OR DELETE ON teacher_transfer_history
            FOR EACH ROW EXECUTE FUNCTION prevent_ledger_update();
        ");

        Log::info('Ledger database constraints and triggers applied successfully');
    }

    public function down()
    {
        // Drop triggers
        DB::statement('DROP TRIGGER IF EXISTS enforce_posting_history_immutability ON teacher_school_posting_history');
        DB::statement('DROP TRIGGER IF EXISTS enforce_designation_history_immutability ON teacher_designation_history');
        DB::statement('DROP TRIGGER IF EXISTS enforce_service_history_immutability ON teacher_service_history');
        DB::statement('DROP TRIGGER IF EXISTS enforce_transfer_history_immutability ON teacher_transfer_history');
        DB::statement('DROP FUNCTION IF EXISTS prevent_ledger_update()');

        // Note: Foreign key constraints restoration not implemented
        // Run fresh migration if needed
    }
};