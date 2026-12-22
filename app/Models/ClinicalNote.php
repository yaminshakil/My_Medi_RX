<?php

namespace App\Models;

use Database\Factories\ClinicalNoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A doctor's own note about a patient. Only the doctor who wrote it may read
 * it, so it is stored encrypted and never added to anything a patient can open.
 */
class ClinicalNote extends Model
{
    /** @use HasFactory<ClinicalNoteFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['doctor_id', 'patient_id', 'note', 'is_flagged', 'follow_up_on'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'note'         => 'encrypted',
            'is_flagged'   => 'boolean',
            'follow_up_on' => 'date:Y-m-d',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
