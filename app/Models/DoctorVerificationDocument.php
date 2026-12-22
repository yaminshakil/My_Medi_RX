<?php

namespace App\Models;

use Database\Factories\DoctorVerificationDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A certificate a doctor sent as proof. The file is private. */
class DoctorVerificationDocument extends Model
{
    /** @use HasFactory<DoctorVerificationDocumentFactory> */
    use HasFactory;

    public const TYPES = ['bmdc_certificate', 'degree_certificate', 'national_id', 'other'];

    public const DISK = 'local';

    protected $fillable = ['doctor_id', 'document_type', 'original_name', 'path'];

    protected $hidden = ['path'];

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }
}
