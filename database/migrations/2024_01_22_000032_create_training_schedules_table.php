<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training Schedules Table (SESSIONS)
     * 
     * PURPOSE: Time-bound execution instances of training programs
     * 
     * SEPARATION:
     * - Training = the program
     * - Training Schedule/Session = specific execution with dates
     * - Attendance = handled in Module 8
     * 
     * RULES:
     * - Multiple schedules can exist for one training
     * - Each schedule has start/end dates
     * - Venue and trainer assignments
     * - Enrollment management
     */
    public function up()
    {
        Schema::create('training_schedules', function (Blueprint $table) {
            $table->id();
            
            // Link to training program
            $table->foreignId('training_id')->constrained('trainings')->onDelete('cascade');
            
            // Schedule identification
            $table->string('schedule_code', 50)->unique()->comment('System-generated (e.g., TRN-2024-001-SCH-01)');
            $table->string('batch_name', 100)->nullable()->comment('Batch 1, Spring 2024, etc.');
            
            // Timing
            $table->date('start_date');
            $table->date('end_date');
            $table->json('session_times')->nullable()->comment('Daily timings (e.g., [{"day":"Monday", "start":"09:00", "end":"13:00"}])');
            
            // Venue
            $table->string('venue_name', 255)->nullable();
            $table->foreignId('venue_school_id')->nullable()->constrained('hierarchy_units')->onDelete('restrict');
            $table->text('venue_address')->nullable();
            $table->string('venue_city', 100)->nullable();
            
            // Online details (if applicable)
            $table->string('online_platform', 100)->nullable()->comment('Zoom, Teams, etc.');
            $table->text('online_link')->nullable();
            $table->string('meeting_id', 100)->nullable();
            $table->string('passcode', 100)->nullable();
            
            // Trainers
            $table->json('trainer_ids')->nullable()->comment('Array of user IDs or external trainer names');
            $table->text('trainer_notes')->nullable();
            
            // Enrollment
            $table->integer('enrolled_count')->default(0);
            $table->integer('max_capacity')->nullable();
            $table->enum('enrollment_status', ['open', 'closed', 'full', 'cancelled'])->default('open');
            
            // Registration
            $table->date('registration_start_date')->nullable();
            $table->date('registration_end_date')->nullable();
            
            // Status
            $table->enum('status', ['scheduled', 'ongoing', 'completed', 'cancelled'])->default('scheduled');
            $table->text('cancellation_reason')->nullable();
            
            // Audit
            $table->foreignId('created_by_user_id')->constrained('users')->onDelete('restrict');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            
            $table->timestamps();
            
            // Indexes
            $table->index('training_id');
            $table->index('schedule_code');
            $table->index('start_date');
            $table->index('status');
            $table->index('enrollment_status');
        });

        DB::statement("
            COMMENT ON TABLE training_schedules IS 'Time-bound training sessions. Multiple schedules per training allowed.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('training_schedules');
    }
};