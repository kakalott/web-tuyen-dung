<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasFactory;

    protected $table = 'companies';
    protected $fillable = [
        'user_id',
        'company_name',
        'description',
        'website_url',
        'tax_code',
        'legal_representative',
        'address',
    ];
    // verification_status, verification_request_status, verification_note, verified_by, verified_at bị ẩn khỏi mass-assignment

    protected $casts = [
        'verified_at'               => 'datetime',
        'verification_submitted_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function jobs()
    {
        return $this->hasMany(Job::class);
    }

    public function verificationDocuments()
    {
        return $this->hasMany(CompanyVerificationDocument::class, 'company_id');
    }

    public function verificationHistories()
    {
        return $this->hasMany(CompanyVerificationHistory::class, 'company_id');
    }
}
