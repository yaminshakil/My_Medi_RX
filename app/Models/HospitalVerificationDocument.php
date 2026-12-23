<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class HospitalVerificationDocument extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'hospital_id',
        'document_type',
        'document_title',
        'document_number',
        'document_path',
        'issued_at',
        'expires_at',
        'verification_status',
        'rejection_reason',
        'verified_by',
        'verified_at',
    ];

    protected $casts = [
        'issued_at'   => 'date',
        'expires_at'  => 'date',
        'verified_at' => 'datetime',
    ];

    protected $hidden = ['document_path'];

    protected $appends = [
        'document_url',
        'document_type_label',
    ];

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    /** Licences are private: the link checks who is asking. */
    public function getDocumentUrlAttribute(): string
    {
        return route('hospital.verification.documents.file', $this->id);
    }

    public function getDocumentTypeLabelAttribute(): string
    {
        return config("hospital.document_types.{$this->document_type}", $this->document_type);
    }
}
