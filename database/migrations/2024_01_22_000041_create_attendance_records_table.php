<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Attendance Records Table
     * 
     * PURPOSE: Individual teacher participation in attendance session
     * 
     * CRITICAL RULES:
     * - Linked to teachers (NOT users)
     * - One record per teacher per session
     * - No duplicates allowed
     * - No updates after session locked
     * - Auditable and tamper-resistant
     * 
     * ATTENDANCE MODES:
     * - QR: Scanned via QR code
     * - Manual: Manually marked by authorized user
     */
    public function up()
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            
            // Links
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->onDelete('cascade');
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade')->comment('Linked to teacher, NOT user');
            
            // Attendance details
            $table->enum('attendance_mode', ['qr', 'manual'])->comment('How attendance was marked');
            $table->timestamp('marked_at')->useCurrent()->comment('When attendance was recorded');
            $table->foreignId('marked_by_user_id')->constrained('users')->onDelete('restrict')->comment('Who marked the attendance');
            
            // Attendance status
            $table->enum('status', ['present', 'absent', 'late', 'excused'])->default('present');
            
            // Manual attendance details (required if attendance_mode = manual)
            $table->text('manual_reason')->nullable()->comment('REQUIRED for manual mode: Why manual entry was made');
            $table->text('remarks')->nullable();
            
            // QR verification (if QR mode)
            $table->string('qr_token_used', 100)->nullable()->comment('QR token scanned (for verification)');
            $table->timestamp('qr_scanned_at')->nullable();
            $table->string('device_info', 255)->nullable()->comment('Device/IP that scanned QR');
            
            // Verification
            $table->boolean('is_verified')->default(false)->comment('Manual entries require verification');
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            $table->timestamp('verified_at')->nullable();
            
            // Tamper protection
            $table->boolean('is_locked')->default(false)->comment('Locked records cannot be modified');
            $table->string('integrity_hash', 64)->nullable()->comment('SHA256 hash for tamper detection');
            
            // Audit
            $table->timestamps();
            $table->softDeletes(); // Soft delete for audit trail
            
            // Prevent duplicate attendance (one record per teacher per session)
            $table->unique(['attendance_session_id', 'teacher_id'], 'unique_teacher_attendance');
            
            // Indexes
            $table->index('attendance_session_id');
            $table->index('teacher_id');
            $table->index('attendance_mode');
            $table->index('status');
            $table->index('marked_at');
            $table->index('is_verified');
            $table->index('is_locked');
        });

        DB::statement("
            COMMENT ON TABLE attendance_records IS 'Individual teacher participation in attendance sessions. Linked to teachers (not users). One record per teacher per session. No updates after lock. Auditable and tamper-resistant.'
        ");

        DB::statement("
            COMMENT ON COLUMN attendance_records.teacher_id IS 'CRITICAL: Linked to teachers table, NOT users table. This is teacher participation, not user attendance.'
        ");

        DB::statement("
            COMMENT ON COLUMN attendance_records.manual_reason IS 'REQUIRED when attendance_mode = manual. Must explain why manual entry was necessary.'
        ");

        DB::statement("
            COMMENT ON COLUMN attendance_records.integrity_hash IS 'SHA256 hash of record for tamper detection. Calculated on creation, verified on read.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('attendance_records');
    }
};