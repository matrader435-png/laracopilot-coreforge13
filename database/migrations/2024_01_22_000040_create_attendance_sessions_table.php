<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Attendance Sessions Table
     * 
     * PURPOSE: Tracks attendance for a specific training schedule instance
     * 
     * SEPARATION:
     * - Attendance Session = one training schedule instance (e.g., Day 1 of training)
     * - Attendance Record = one teacher's participation in that session
     * 
     * CRITICAL RULES:
     * - One session per training_schedule_id per session_date
     * - Closed or locked sessions are READ-ONLY
     * - QR tokens are time-bound
     * - QR tokens auto-expire after qr_expires_at
     */
    public function up()
    {
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            
            // Link to training schedule
            $table->foreignId('training_schedule_id')
                ->constrained('training_schedules')
                ->onDelete('cascade');
            
            // Session identification
            $table->date('session_date')->comment('Date of this attendance session');
            $table->string('session_name', 100)->nullable()->comment('Day 1, Morning Session, etc.');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            
            // QR-based attendance
            $table->string('qr_token', 100)->nullable()->unique()->comment('Time-bound QR token for this session');
            $table->timestamp('qr_generated_at')->nullable();
            $table->timestamp('qr_expires_at')->nullable()->comment('QR token expiry timestamp');
            $table->boolean('qr_enabled')->default(true)->comment('Allow QR scanning');
            
            // Session status
            $table->enum('status', ['scheduled', 'open', 'closed', 'locked'])->default('scheduled')
                ->comment('scheduled: Not started, open: QR active, closed: No more scans, locked: Finalized');
            
            // Attendance statistics (derived from attendance_records)
            $table->integer('total_expected')->default(0)->comment('Total enrolled teachers');
            $table->integer('total_present')->default(0)->comment('READ-ONLY: Count of present records');
            $table->integer('total_absent')->default(0)->comment('READ-ONLY: Count of absent records');
            $table->integer('total_late')->default(0)->comment('READ-ONLY: Count of late records');
            $table->decimal('attendance_percentage', 5, 2)->nullable()->comment('READ-ONLY: (present / expected) * 100');
            
            // Lock details
            $table->timestamp('locked_at')->nullable()->comment('When session was finalized');
            $table->foreignId('locked_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            $table->text('lock_reason')->nullable();
            
            // Audit
            $table->foreignId('created_by_user_id')->constrained('users')->onDelete('restrict');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            $table->timestamps();
            
            // Prevent duplicate sessions (one per schedule per date)
            $table->unique(['training_schedule_id', 'session_date'], 'unique_session_per_day');
            
            // Indexes
            $table->index('training_schedule_id');
            $table->index('session_date');
            $table->index('status');
            $table->index('qr_token');
            $table->index('qr_expires_at');
        });

        DB::statement("
            COMMENT ON TABLE attendance_sessions IS 'Attendance tracking for training schedule instances. One session per schedule per day. Locked sessions are read-only.'
        ");

        DB::statement("
            COMMENT ON COLUMN attendance_sessions.qr_token IS 'Time-bound QR token. Expires after qr_expires_at. Must not encode sensitive data.'
        ");

        DB::statement("
            COMMENT ON COLUMN attendance_sessions.total_present IS 'READ-ONLY: Updated by AttendanceService when records are marked. Do not update directly.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('attendance_sessions');
    }
};