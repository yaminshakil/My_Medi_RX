<?php

namespace App\Models;

use App\Observers\PrescriptionObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[ObservedBy(PrescriptionObserver::class)]
class Prescription extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'patient_id',
        'doctor_id',
        'followup_date',
        'diagnosis',
        'symptoms',
        'vital_id',
        'instructions',
        'follow_up_advice',
        'status',
        'onexaminations',
        'investigations',
        'prescription_number',
        'appointment_id',
        'is_followup',
        'chamber_id',
        'header_left',
        'header_right',
        'header_right',
        'footer_info',
        'chamber_logo',
        'signature_path',
        'doctor_registration_no',
        'doctor_qualification',
        'language',
    ];

    protected $hidden = ['signature_path'];

    protected $casts = [
        'followup_date'  => 'date',
        'symptoms'       => 'array',
        'onexaminations' => 'array',
        'investigations' => 'array',
    ];

    // ✅ Tell Laravel to use uuid instead of id for route binding
    public function getRouteKeyName()
    {
        return 'uuid';
    }

    protected static function booted()
    {
        static::creating(function ($prescription) {
            if (empty($prescription->uuid)) {
                $prescription->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * The PDF maker cannot draw Bangla, so such a prescription uses the print page.
     */
    public function hasBangla(): bool
    {
        return $this->language === 'bn' || preg_match('/\p{Bengali}/u', (string) json_encode([
            $this->patient?->name, $this->doctor?->name, $this->header_left, $this->header_right, $this->footer_info,
            $this->symptoms, $this->onexaminations, $this->investigations, $this->diagnosis, $this->instructions, $this->follow_up_advice,
            $this->medications->map->only(['type', 'strength', 'dosage', 'duration', 'advice', 'meal_time']),
        ], JSON_UNESCAPED_UNICODE)) === 1;
    }

    /**
     * The doctor's degrees and BMDC number, unless the chamber's own heading already prints them.
     *
     * @return list<string>
     */
    public function doctorCredentials(): array
    {
        $heading = mb_strtolower(strip_tags($this->header_left.' '.$this->header_right));

        return collect([
            $this->doctor_qualification,
            $this->doctor_registration_no ? "BMDC Reg. No. {$this->doctor_registration_no}" : null,
        ])->filter(fn (?string $line, int $index): bool => filled($line)
            && ! str_contains($heading, mb_strtolower((string) ($index === 0 ? $this->doctor_qualification : $this->doctor_registration_no))))->values()->all();
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id', 'id')->withTrashed();
    }

    public function vitals()
    {
        return $this->belongsTo(Vital::class, 'vital_id');
    }

    public function medications()
    {
        return $this->hasMany(PrescriptionMedicine::class, 'prescription_id', 'id');
    }

    public function gynaeHistory()
    {
        return $this->hasOne(GynaeHistory::class);
    }

    public function pharmacyOrders()
    {
        return $this->hasMany(PharmacyPrescriptionOrder::class);
    }

    public function latestPharmacyOrder()
    {
        return $this->hasOne(PharmacyPrescriptionOrder::class)->latestOfMany();
    }

    public function flags()
    {
        return $this->hasMany(PrescriptionFlag::class);
    }

    public function scans()
    {
        return $this->hasMany(PrescriptionScan::class);
    }

    public function qrCodes()
    {
        return $this->hasMany(PrescriptionQrCode::class);
    }
}
