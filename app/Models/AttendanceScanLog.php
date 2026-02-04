<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Attendance Scan Log Model
 * 
 * PURPOSE: Immutable audit trail for all QR scan attempts
 * 
 * RULES:
 * - Every QR scan attempt is logged
 * - Failed scans are logged with reason
 * - No updates or deletes (immutable)
 * - Used for security analysis
 */
class AttendanceScanLog extends Model
{
    protected $fillable = [
        'attendance_session_id',
        'qr_token_scanned',
        'scanned_at',
        'scanned_by_user_id',
        'teacher_id',
        'result',
        'failure_reason',
        'failure_type',
        'device_info',
        'ip_address',
        'user_agent',
        'attendance_record_id'
    ];

    protected $casts = [
        'attendance_session_id' => 'integer',
        'scanned_at' => 'datetime',
        'scanned_by_user_id' => 'integer',
        'teacher_id' => 'integer',
        'attendance_record_id' => 'integer'
    ];

    /**
     * Relationships
     */

    public function attendanceSession()
    {
        return $this->belongsTo(AttendanceSession::class);
    }

    public function scannedBy()
    {
        return $this->belongsTo(User::class, 'scanned_by_user_id');
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function attendanceRecord()
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    /**
     * Query Scopes
     */

    public function scopeSuccess($query)
    {
        return $query->where('result', 'success');
    }

    public function scopeFailure($query)
    {
        return $query->where('result', 'failure');
    }

    public function scopeRecent($query, int $hours = 24)
    {
        return $query->where('scanned_at', '>=', now()->subHours($hours));
    }

    /**
     * Business Logic
     */

    public function isSuccess(): bool
    {
        return $this->result === 'success';
    }

    public function isFailure(): bool
    {
        return $this->result === 'failure';
    }

    /**
     * Prevent updates (immutable)
     */
    public function update(array $attributes = [], array $options = [])
    {
        throw new \LogicException('AttendanceScanLog records are immutable and cannot be updated.');
    }

    /**
     * Prevent deletes (immutable)
     */
    public function delete()
    {
        throw new \LogicException('AttendanceScanLog records are immutable and cannot be deleted.');
    }
}