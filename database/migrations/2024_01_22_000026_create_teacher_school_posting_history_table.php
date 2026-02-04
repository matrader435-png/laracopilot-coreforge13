<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Teacher School Posting History (LEDGER TABLE)
     * 
     * PURPOSE: Append-only ledger of all school postings/transfers
     * 
     * CRITICAL RULES:
     * - Every school change = new row
     * - Old rows NEVER modified
     * - One active posting at a time
     * - No overlapping date ranges
     * - Current school is DERIVED from this ledger
     * - School history reconstructible for any date
     * 
     * FORBIDDEN:
     * - Updates to existing rows
     * - Hard deletes
     * - Direct updates to teachers.current_school_id
     */
    public function up()
    {
        Schema::create('teacher_school_posting_history', function (Blueprint $table) {
            $table->id();
            
            // Teacher reference
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // School reference
            $table->foreignId('school_id')->constrained('hierarchy_units')->onDelete('restrict');
            
            // Posting type
            $table->enum('posting_type', [
                'initial_posting',     // First appointment
                'transfer',            // Routine transfer
                'promotion_transfer',  // Transfer due to promotion
                'request_transfer',    // On teacher's request
                'administrative',      // Administrative reasons
                'attachment',          // Temporary attachment
                'deputation'           // Deputation to another organization
            ]);
            
            // Time period (CRITICAL: effective_to determines active posting)
            $table->date('effective_from')->comment('Start date of posting');
            $table->date('effective_to')->nullable()->comment('End date (NULL = currently active)');
            
            // Official documentation
            $table->string('order_reference', 200)->nullable()->comment('Official order/notification number');
            $table->date('order_date')->nullable();
            $table->text('remarks')->nullable();
            
            // Audit trail (WHO recorded this)
            $table->foreignId('created_by_user_id')->constrained('users')->onDelete('restrict');
            $table->timestamp('created_at')->useCurrent();
            
            // No updated_at (append-only)
            $table->timestamp('updated_at')->nullable()->comment('Should remain NULL - append-only table');
            
            // Indexes for common queries
            $table->index('teacher_id');
            $table->index('school_id');
            $table->index('effective_from');
            $table->index('effective_to');
            $table->index(['teacher_id', 'effective_to']); // Find active posting
            $table->index(['teacher_id', 'effective_from', 'effective_to']); // Date range queries
            
            // Prevent overlapping postings (database constraint)
            // Note: This is enforced in service layer
        });

        DB::statement("
            COMMENT ON TABLE teacher_school_posting_history IS 'LEDGER TABLE: Append-only school posting history. Current school derived from active row (effective_to IS NULL). No updates/deletes allowed.'
        ");

        DB::statement("
            COMMENT ON COLUMN teacher_school_posting_history.effective_to IS 'NULL = currently active posting. Set date to close posting.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('teacher_school_posting_history');
    }
};