<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CompanyVerificationDocument extends Model
{
    use HasFactory;

    protected $table = 'company_verification_documents';

    protected $fillable = [
        'company_id',
        'document_type',
        'original_filename',
        'storage_key',
        'mime_type',
        'file_size',
        'uploaded_by',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
