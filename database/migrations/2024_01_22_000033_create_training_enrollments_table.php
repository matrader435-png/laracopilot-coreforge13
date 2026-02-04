<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training Enrollments Table
     * 
     * PURPOSE: Track teacher enrollment in training schedules
     * 
     * CRITICAL:
     * - Links teacher to specific schedule (not just training)
     * - Enrollment status workflow
     * - Completion tracking (completion_status, completion_date)
     * - Certificate issuance tracking
     * 
     * DOES NOT INCLUDE:
     * - Attendance records (Module 8 - separate table)
     * - Assessment scores (Module 9)
     * - Credit hours earned (Module 7 - Credit Ledger)
     */
    public function up()
    {
        Schema::create('training_enrollments', function (Blueprint $table) {
            $table->id();
            
            // Links
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            $table->foreignId('training_schedule_id')->constrained('training_schedules')->onDelete('cascade');
            
            // Enrollment details
            $table->enum('enrollment_type', ['voluntary', 'assigned', 'mandatory'])->default('voluntary');
            $table->date('enrollment_date')->comment('When teacher enrolled');
            
            // Status workflow
            $table->enum('enrollment_status', [
                'pending',           // Awaiting approval
                'approved',          // Approved, can attend
                'rejected',          // Not approved
                'withdrawn',         // Teacher withdrew
                'completed',         // Successfully completed
                'incomplete'         // Did not complete
            ])->default('pending');
            
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('restrict');
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('withdrawal_reason')->nullable();
            
            // Completion tracking
            $table->enum('completion_status', ['not_started', 'in_progress', 'completed', 'failed'])->default('not_started');
            $table->date('completion_date')->nullable();
            $table->decimal('completion_percentage', 5, 2)->nullable()->comment('For partial completions');
            
            // Certificate
            $table->boolean('certificate_issued')->default(false);
            $table->string('certificate_number', 100)->nullable();
            $table->date('certificate_issue_date')->nullable();
            
            // Attendance summary (derived from Module 8)
            $table->integer('sessions_attended')->default(0)->comment('READ-ONLY: Updated by Attendance Module');
            $table->integer('total_sessions')->default(0);
            $table->decimal('attendance_percentage', 5, 2)->nullable();
            
            // Assessment summary (derived from Module 9)
            $table->decimal('assessment_score', 5, 2)->nullable()->comment('READ-ONLY: Updated by Assessment Module');
            $table->enum('assessment_result', ['pass', 'fail', 'pending'])->nullable();
            
            // Credit hours (READ-ONLY - calculated by Credit Ledger)
            $table->decimal('credit_hours_earned', 5, 2)->nullable()->comment('READ-ONLY: Calculated by Credit Module');
            
            // Feedback
            $table->text('teacher_feedback')->nullable();
            $table->integer('rating')->nullable()->comment('1-5 rating');
            
            // Audit
            $table->foreignId('enrolled_by_user_id')->constrained('users')->onDelete('restrict')->comment('Who enrolled the teacher');
            $table->timestamps();
            
            // Prevent duplicate enrollments
            $table->unique(['teacher_id', 'training_schedule_id'], 'unique_enrollment');
            
            // Indexes
            $table->index('teacher_id');
            $table->index('training_schedule_id');
            $table->index('enrollment_status');
            $table->index('completion_status');
            $table->index('enrollment_date');
        });

        DB::statement("
            COMMENT ON TABLE training_enrollments IS 'Teacher enrollment in training schedules. Tracks enrollment, completion, certificates. Attendance/assessment data linked from other modules.'
        ");

        DB::statement("
            COMMENT ON COLUMN training_enrollments.sessions_attended IS 'READ-ONLY: Updated by Attendance Module (Module 8). Do not update directly.'
        ");

        DB::statement("
            COMMENT ON COLUMN training_enrollments.assessment_score IS 'READ-ONLY: Updated by Assessment Module (Module 9). Do not update directly.'
        ");

        DB::statement("
            COMMENT ON COLUMN training_enrollments.credit_hours_earned IS 'READ-ONLY: Calculated by Credit Ledger Module (Module 7). Do not update directly.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('training_enrollments');
    }
};