<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Attendance Scan Logs Table
     * 
     * PURPOSE: Audit trail for all QR scan attempts (success and failure)
     * 
     * RULES:
     * - Every QR scan attempt is logged
     * - Failed scans are logged with reason
     * - Used for security analysis and debugging
     * - Immutable (no updates or deletes)
     */
    public function up()
    {
        Schema::create('attendance_scan_logs', function (Blueprint $table) {
            $table->id();
            
            // Scan details
            $table->foreignId('attendance_session_id')->nullable()->constrained('attendance_sessions')->onDelete('cascade');
            $table->string('qr_token_scanned', 100)->comment('QR token that was scanned');
            $table->timestamp('scanned_at')->useCurrent();
            
            // User/Teacher identification
            $table->foreignId('scanned_by_user_id')->nullable()->constrained('users')->onDelete('set null')->comment('User who scanned');
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->onDelete('set null')->comment('Teacher identified from scan');
            
            // Scan result
            $table->enum('result', ['success', 'failure'])->comment('Whether scan succeeded');
            $table->string('failure_reason', 255)->nullable()->comment('Why scan failed');
            $table->enum('failure_type', [
                'invalid_token',
                'expired_token',
                'session_closed',
                'session_not_found',
                'teacher_not_found',
                'duplicate_scan',
                'unauthorized',
                'other'
            ])->nullable();
            
            // Device info
            $table->string('device_info', 255)->nullable()->comment('Device/browser used');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            
            // Resulting attendance record (if success)
            $table->foreignId('attendance_record_id')->nullable()->constrained('attendance_records')->onDelete('set null');
            
            // Timestamps (immutable)
            $table->timestamps();
            
            // Indexes
            $table->index('attendance_session_id');
            $table->index('qr_token_scanned');
            $table->index('scanned_by_user_id');
            $table->index('teacher_id');
            $table->index('result');
            $table->index('scanned_at');
        });

        DB::statement("
            COMMENT ON TABLE attendance_scan_logs IS 'Immutable audit trail for all QR scan attempts. Logs both successes and failures for security analysis.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('attendance_scan_logs');
    }
};