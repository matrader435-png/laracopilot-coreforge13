<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Attendance Record Model
 * 
 * PURPOSE: Individual teacher participation in attendance session
 * 
 * CRITICAL RULES:
 * - Linked to teachers (NOT users)
 * - One record per teacher per session
 * - No duplicates allowed
 * - No updates after locked
 * - Auditable and tamper-resistant
 */
class AttendanceRecord extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'attendance_session_id',
        'teacher_id',
        'attendance_mode',
        'marked_at',
        'marked_by_user_id',
        'status',
        'manual_reason',
        'remarks',
        'qr_token_used',
        'qr_scanned_at',
        'device_info',
        'is_verified',
        'verified_by_user_id',
        'verified_at',
        'is_locked'
    ];

    protected $casts = [
        'attendance_session_id' => 'integer',
        'teacher_id' => 'integer',
        'marked_at' => 'datetime',
        'qr_scanned_at' => 'datetime',
        'is_verified' => 'boolean',
        'verified_at' => 'datetime',
        'is_locked' => 'boolean',
        'deleted_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function attendanceSession()
    {
        return $this->belongsTo(AttendanceSession::class);
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function markedBy()
    {
        return $this->belongsTo(User::class, 'marked_by_user_id');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopePresent($query)
    {
        return $query->where('status', 'present');
    }

    public function scopeAbsent($query)
    {
        return $query->where('status', 'absent');
    }

    public function scopeLate($query)
    {
        return $query->where('status', 'late');
    }

    public function scopeQrMode($query)
    {
        return $query->where('attendance_mode', 'qr');
    }

    public function scopeManualMode($query)
    {
        return $query->where('attendance_mode', 'manual');
    }

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    public function scopeUnverified($query)
    {
        return $query->where('is_verified', false);
    }

    public function scopeLocked($query)
    {
        return $query->where('is_locked', true);
    }

    /**
     * Business Logic
     */

    public function isPresent(): bool
    {
        return $this->status === 'present';
    }

    public function isAbsent(): bool
    {
        return $this->status === 'absent';
    }

    public function isLate(): bool
    {
        return $this->status === 'late';
    }

    public function isQrMode(): bool
    {
        return $this->attendance_mode === 'qr';
    }

    public function isManualMode(): bool
    {
        return $this->attendance_mode === 'manual';
    }

    public function isVerified(): bool
    {
        return $this->is_verified;
    }

    public function isLocked(): bool
    {
        return $this->is_locked;
    }

    public function canModify(): bool
    {
        return !$this->is_locked && !$this->attendanceSession->isLocked();
    }

    /**
     * Generate integrity hash
     * 
     * TAMPER-RESISTANT: Hash of critical fields
     * Used to detect if record was modified after creation
     */
    public function generateIntegrityHash(): string
    {
        $data = [
            $this->attendance_session_id,
            $this->teacher_id,
            $this->attendance_mode,
            $this->marked_at->toDateTimeString(),
            $this->marked_by_user_id,
            $this->status
        ];
        
        return hash('sha256', implode('|', $data));
    }

    /**
     * Verify integrity hash
     * 
     * Returns true if hash matches, false if tampered
     */
    public function verifyIntegrity(): bool
    {
        if (empty($this->integrity_hash)) {
            return false;
        }
        
        $calculatedHash = $this->generateIntegrityHash();
        return hash_equals($this->integrity_hash, $calculatedHash);
    }

    /**
     * Boot method - automatically set integrity hash on creation
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($record) {
            if (empty($record->integrity_hash)) {
                $record->integrity_hash = $record->generateIntegrityHash();
            }
        });
    }
}