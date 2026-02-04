<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Teacher Qualification Model
 * 
 * PURPOSE: Store academic and professional qualifications
 */
class TeacherQualification extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'teacher_id',
        'qualification_type',
        'degree_title',
        'major_subject',
        'institution',
        'university',
        'year_obtained',
        'grade_division',
        'cgpa',
        'is_verified',
        'verification_date',
        'verified_by',
        'certificate_number',
        'document_path',
        'remarks',
        'created_by'
    ];

    protected $casts = [
        'year_obtained' => 'integer',
        'cgpa' => 'decimal:2',
        'is_verified' => 'boolean',
        'verification_date' => 'date',
        'deleted_at' => 'datetime'
    ];

    /**
     * Relationships
     */

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Query Scopes
     */

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    public function scopeUnverified($query)
    {
        return $query->where('is_verified', false);
    }

    public function scopeAcademic($query)
    {
        return $query->where('qualification_type', 'academic');
    }

    public function scopeProfessional($query)
    {
        return $query->where('qualification_type', 'professional');
    }
}