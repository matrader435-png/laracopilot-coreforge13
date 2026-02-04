<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Training Resource Model
 * 
 * PURPOSE: Training materials, documents, links
 * 
 * TYPES:
 * - Course materials (slides, handouts)
 * - Reading materials
 * - Video links
 * - Assessment documents
 * - Reference materials
 * 
 * RULES:
 * - Linked to training program (not specific schedule)
 * - Access control (public, enrolled_only, completed_only)
 * - File storage or external URLs
 */
class TrainingResource extends Model
{
    protected $fillable = [
        'training_id',
        'title',
        'description',
        'resource_type',
        'file_name',
        'file_path',
        'file_type',
        'file_size',
        'external_url',
        'access_level',
        'is_downloadable',
        'sort_order',
        'is_active',
        'uploaded_by_user_id'
    ];

    protected $casts = [
        'training_id' => 'integer',
        'file_size' => 'integer',
        'is_downloadable' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean'
    ];

    /**
     * Relationships
     */

    public function training()
    {
        return $this->belongsTo(Training::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /**
     * Query Scopes
     */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order');
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('resource_type', $type);
    }

    public function scopePublic($query)
    {
        return $query->where('access_level', 'public');
    }

    /**
     * Business Logic
     */

    public function isFile(): bool
    {
        return !empty($this->file_path);
    }

    public function isExternalLink(): bool
    {
        return !empty($this->external_url);
    }

    public function isPubliclyAccessible(): bool
    {
        return $this->access_level === 'public';
    }

    public function getFileSizeInMB(): ?float
    {
        if (!$this->file_size) {
            return null;
        }
        return round($this->file_size / 1024 / 1024, 2);
    }
}