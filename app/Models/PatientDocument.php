<?php

namespace App\Models;

use App\Enums\PatientDocumentCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A file a hospital keeps for a patient (lab report, imaging, previous report...).
 * Files live on the private disk and are only served through an access check.
 */
class PatientDocument extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'hospital_id',
        'patient_id',
        'category',
        'title',
        'document_date',
        'notes',
        'disk',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'uploaded_by',
    ];

    protected $hidden = ['disk', 'file_path'];

    protected function casts(): array
    {
        return [
            'category'      => PatientDocumentCategory::class,
            'document_date' => 'date',
            'file_size'     => 'integer',
        ];
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    /**
     * Whether a browser can show the file itself (PDFs and images).
     */
    public function isViewableInline(): bool
    {
        return $this->mime_type === 'application/pdf' || str_starts_with($this->mime_type, 'image/');
    }
}
