<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One use of a prescription's QR code. */
class PrescriptionScan extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['prescription_id', 'source', 'user_id'];

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /** Opening the same code again within ten minutes is one use, not two. */
    public static function note(int $prescriptionId, string $source, ?User $user = null): void
    {
        rescue(function () use ($prescriptionId, $source, $user): void {
            $scan = ['prescription_id' => $prescriptionId, 'source' => $source, 'user_id' => $user?->id];

            if (! self::query()->where($scan)->where('created_at', '>', now()->subMinutes(10))->exists()) {
                self::query()->create($scan);
            }
        });
    }
}
