<?php

namespace App\Models;

use Database\Factories\PrescriptionFlagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something about a prescription that a person should look at. It is a question, not a verdict. */
class PrescriptionFlag extends Model
{
    /** @use HasFactory<PrescriptionFlagFactory> */
    use HasFactory;

    protected $fillable = ['prescription_id', 'rule', 'severity', 'reason', 'status', 'created_by', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }
}
