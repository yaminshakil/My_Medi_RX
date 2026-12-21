<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientBackup extends Model
{
    protected $fillable = ['patient_id', 'is_automatic', 'payload', 'summary'];

    protected $hidden = ['payload'];

    /**
     * The payload holds medical records, so it is only ever stored encrypted.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_automatic' => 'boolean',
            'summary'      => 'array',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
