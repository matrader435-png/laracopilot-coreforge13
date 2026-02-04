<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Assessment Evidence Model
 * 
 * PURPOSE: Store supporting evidence (files, links, text) for assessment results
 * 
 * CRITICAL RULES:
 * - Evidence is versioned (old versions retained)
 * - Locked evidence cannot be replaced
 * - Evidence may be added only before lock
 * - Deletion is FORBIDDEN
 * - File integrity verified via SHA256 hash
 */
class AssessmentEvidence extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'assessment_result_id',
        'evidence_type',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'file_hash',
        'evidence_url',
        'evidence_text',
        'title',
        'description',
        'version',
        'replaces_evidence_id',
        'is_current_version',
        'is_locked',
        'locked_at',
        'locked_by_user_id',
        'uploaded_by_user_id',
        'uploaded_at'
    ];

    protected $casts = [
        'assessment_result_id' => 'integer',
        'file_size' => 'integer',
        'version' => 'integer',
        'replaces_evidence_id' => 'integer',
        'is_current_version' => 'boolean',
        'is_locked' => 'boolean',
        'locked_at' => 'datetime',
        'uploaded_at' => 'datetime',
        'deleted_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function assessmentResult()
    {
        return $this->belongsTo(AssessmentResult::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function lockedBy()
    {
        return $this->belongsTo(User::class, 'locked_by_user_id');
    }

    public function replacesEvidence()
    {
        return $this->belongsTo(AssessmentEvidence::class, 'replaces_evidence_id');
    }

    public function replacements()
    {
        return $this->hasMany(AssessmentEvidence::class, 'replaces_evidence_id');
    }

    /**
     * Query Scopes
     */

    public function scopeCurrentVersion($query)
    {
        return $query->where('is_current_version', true);
    }

    public function scopeFileType($query)
    {
        return $query->where('evidence_type', 'file');
    }

    public function scopeUrlType($query)
    {
        return $query->where('evidence_type', 'url');
    }

    public function scopeTextType($query)
    {
        return $query->where('evidence_type', 'text');
    }

    public function scopeLocked($query)
    {
        return $query->where('is_locked', true);
    }

    /**
     * Business Logic
     */

    public function isFileType(): bool
    {
        return $this->evidence_type === 'file';
    }

    public function isUrlType(): bool
    {
        return $this->evidence_type === 'url';
    }

    public function isTextType(): bool
    {
        return $this->evidence_type === 'text';
    }

    public function isCurrentVersion(): bool
    {
        return $this->is_current_version;
    }

    public function isLocked(): bool
    {
        return $this->is_locked;
    }

    public function canReplace(): bool
    {
        return !$this->is_locked && $this->is_current_version;
    }

    /**
     * Generate file hash (SHA256)
     */
    public function generateFileHash(): ?string
    {
        if (!$this->isFileType() || empty($this->file_path)) {
            return null;
        }

        if (!Storage::disk('private')->exists($this->file_path)) {
            return null;
        }

        $fileContent = Storage::disk('private')->get($this->file_path);
        return hash('sha256', $fileContent);
    }

    /**
     * Verify file integrity
     * 
     * Returns true if hash matches stored hash
     */
    public function verifyFileIntegrity(): bool
    {
        if (!$this->isFileType() || empty($this->file_hash)) {
            return false;
        }

        $currentHash = $this->generateFileHash();
        return $currentHash && hash_equals($this->file_hash, $currentHash);
    }

    /**
     * Get download URL (temporary signed URL for security)
     */
    public function getDownloadUrl(int $expiresInMinutes = 60): ?string
    {
        if (!$this->isFileType() || empty($this->file_path)) {
            return null;
        }

        if (!Storage::disk('private')->exists($this->file_path)) {
            return null;
        }

        return Storage::disk('private')->temporaryUrl(
            $this->file_path,
            now()->addMinutes($expiresInMinutes)
        );
    }

    /**
     * Format file size (bytes to human-readable)
     */
    public function getFormattedFileSizeAttribute(): ?string
    {
        if (!$this->file_size) {
            return null;
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $size = $this->file_size;
        $unitIndex = 0;

        while ($size >= 1024 && $unitIndex < count($units) - 1) {
            $size /= 1024;
            $unitIndex++;
        }

        return round($size, 2) . ' ' . $units[$unitIndex];
    }

    /**
     * Prevent deletion (FORBIDDEN)
     */
    public function delete()
    {
        throw new \LogicException('Evidence deletion is FORBIDDEN. Evidence must be retained for audit trail. Use versioning to replace evidence.');
    }

    /**
     * Prevent force deletion (FORBIDDEN)
     */
    public function forceDelete()
    {
        throw new \LogicException('Evidence deletion is FORBIDDEN. Evidence must be retained permanently for audit compliance.');
    }

    /**
     * Prevent modification if locked
     */
    protected static function boot()
    {
        parent::boot();
        
        static::updating(function ($evidence) {
            if ($evidence->is_locked) {
                throw new \LogicException('Cannot modify locked evidence. Evidence is read-only after lock.');
            }
        });
    }
}