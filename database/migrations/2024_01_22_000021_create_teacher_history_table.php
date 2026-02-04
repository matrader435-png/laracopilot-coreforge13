<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Teacher History Table
     * 
     * PURPOSE: Version all changes to teacher professional status
     * 
     * VERSIONED CHANGES (SRS 4.2A):
     * - Designation changes
     * - School posting changes
     * - Employment status changes
     * - BPS/Scale changes
     * - Cadre changes (promotions)
     * 
     * IMMUTABILITY RULES:
     * - Records are append-only
     * - No updates allowed
     * - No hard deletes
     * - Full audit trail preserved
     */
    public function up()
    {
        Schema::create('teacher_history', function (Blueprint $table) {
            $table->id();
            
            // Teacher reference
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // Change tracking
            $table->enum('change_type', [
                'initial_appointment',
                'designation_change',
                'school_transfer',
                'promotion',
                'status_change',
                'bps_change',
                'cadre_change',
                'deputation',
                'return_from_deputation',
                'retirement'
            ]);
            
            // Old values (before change)
            $table->string('old_designation', 100)->nullable();
            $table->string('old_cadre', 50)->nullable();
            $table->integer('old_bps')->nullable();
            $table->foreignId('old_school_id')->nullable()->constrained('hierarchy_units')->onDelete('restrict');
            $table->string('old_employment_status', 50)->nullable();
            
            // New values (after change)
            $table->string('new_designation', 100);
            $table->string('new_cadre', 50);
            $table->integer('new_bps');
            $table->foreignId('new_school_id')->nullable()->constrained('hierarchy_units')->onDelete('restrict');
            $table->string('new_employment_status', 50);
            
            // Change metadata
            $table->date('effective_date')->comment('Date when change took effect');
            $table->string('order_number', 100)->nullable()->comment('Official notification/order number');
            $table->date('order_date')->nullable();
            $table->text('justification')->nullable()->comment('Reason for change');
            $table->text('remarks')->nullable();
            
            // Audit trail
            $table->foreignId('changed_by')->constrained('users')->onDelete('restrict')->comment('User who recorded this change');
            $table->timestamp('recorded_at')->useCurrent()->comment('When this record was created');
            
            // Timestamps (no soft delete - history is permanent)
            $table->timestamps();
            
            // Indexes
            $table->index('teacher_id');
            $table->index('change_type');
            $table->index('effective_date');
            $table->index(['teacher_id', 'effective_date']);
        });

        DB::statement("
            COMMENT ON TABLE teacher_history IS 'Immutable version history of teacher professional changes. Append-only, no deletes, full audit trail.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('teacher_history');
    }
};