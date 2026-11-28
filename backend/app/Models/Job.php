<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Job extends Model
{
    use HasFactory;

    protected $table = 'jobs';
    // Ẩn review_status, publication_status, rejection_reason, hidden_reason, reviewed_by khỏi mass-assignment
    protected $fillable = [
        'company_id', 'title', 'description', 'requirements_text', 
        'job_group_id', 'employment_type_id', 'work_mode_id', 
        'seniority_level_id', 'expires_at',
        'pending_revision_payload', 'pending_revision_submitted_at', 'revision_rejection_reason',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'pending_revision_payload' => 'array',
        'pending_revision_submitted_at' => 'datetime',
    ];

    public function hasPendingRevision(): bool
    {
        return !empty($this->pending_revision_payload);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function jobSkills()
    {
        return $this->hasMany(JobSkill::class, 'job_id');
    }

    public function skills()
    {
        return $this->belongsToMany(Skill::class, 'job_skills', 'job_id', 'skill_id')
            ->withPivot('requirement_type');
    }

    // Các quan hệ tới bảng danh mục
    public function jobGroup() { return $this->belongsTo(JobGroup::class); }
    public function employmentType() { return $this->belongsTo(EmploymentType::class); }
    public function workMode() { return $this->belongsTo(WorkMode::class); }
    public function seniorityLevel() { return $this->belongsTo(SeniorityLevel::class); }
}
