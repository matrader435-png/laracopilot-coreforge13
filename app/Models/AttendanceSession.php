<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Attendance Session Model
 * 
 * PURPOSE: Represents attendance tracking for a training schedule instance
 * 
 * SEPARATION:
 * - AttendanceSession = one training schedule instance (e.g., Day 1)
 * - AttendanceRecord = one teacher's participation
 * 
 * CRITICAL RULES:
 * - One session per training_schedule_id per session_date
 * - Closed or locked sessions are READ-ONLY
 * - QR tokens are time-bound and auto-expire
 */
class AttendanceSession extends Model
{
    protected $fillable = [
        'training_schedule_id',
        'session_date',
        'session_name',
        'start_time',
        'end_time',
        'qr_token',
        'qr_generated_at',
        'qr_expires_at',
        'qr_enabled',
        'status',
        'total_expected',
        'locked_at',
        'locked_by_user_id',
        'lock_reason',
        'created_by_user_id',
        'updated_by_user_id'
    ];

    protected $casts = [
        'training_schedule_id' => 'integer',
        'session_date' => 'date',
        'qr_generated_at' => 'datetime',
        'qr_expires_at' => 'datetime',
        'qr_enabled' => 'boolean',
        'total_expected' => 'integer',
        'total_present' => 'integer',
        'total_absent' => 'integer',
        'total_late' => 'integer',
        'attendance_percentage' => 'decimal:2',
        'locked_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function trainingSchedule()
    {
        return $this->belongsTo(TrainingSchedule::class);
    }

    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function scanLogs()
    {
        return $this->hasMany(AttendanceScanLog::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function lockedBy()
    {
        return $this->belongsTo(User::class, 'locked_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function scopeClosed($query)
    {
        return $query->where('status', 'closed');
    }

    public function scopeLocked($query)
    {
        return $query->where('status', 'locked');
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', ['open', 'scheduled']);
    }

    public function scopeToday($query)
    {
        return $query->whereDate('session_date', today());
    }

    public function scopeWithValidQr($query)
    {
        return $query->where('qr_enabled', true)
            ->whereNotNull('qr_token')
            ->where('qr_expires_at', '>', now());
    }

    /**
     * Business Logic
     */

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }

    public function isReadOnly(): bool
    {
        return in_array($this->status, ['closed', 'locked']);
    }

    public function hasValidQr(): bool
    {
        return $this->qr_enabled 
            && !empty($this->qr_token) 
            && $this->qr_expires_at > now();
    }

    public function qrIsExpired(): bool
    {
        return $this->qr_expires_at && $this->qr_expires_at <= now();
    }

    public function canScanQr(): bool
    {
        return $this->isOpen() && $this->hasValidQr();
    }

    /**
     * Generate QR token
     * 
     * RULES:
     * - Token must be unique
     * - Token must not encode sensitive data
     * - Token expires after specified minutes
     */
    public static function generateQrToken(): string
    {
        do {
            $token = Str::random(32); // Random 32-character string
        } while (self::where('qr_token', $token)->exists());
        
        return $token;
    }

    /**
     * Recalculate attendance statistics
     * 
     * CRITICAL: This is a READ-ONLY update
     * Should only be called by AttendanceService
     */
    public function recalculateStatistics(): void
    {
        $records = $this->attendanceRecords;
        
        $this->total_present = $records->where('status', 'present')->count();
        $this->total_absent = $records->where('status', 'absent')->count();
        $this->total_late = $records->where('status', 'late')->count();
        
        if ($this->total_expected > 0) {
            $this->attendance_percentage = round(($this->total_present / $this->total_expected) * 100, 2);
        }
        
        $this->saveQuietly(); // Save without triggering events
    }
}