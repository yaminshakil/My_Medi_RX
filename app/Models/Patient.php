<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Patient extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name', 'date_of_birth', 'age', 'gender',
        'phone', 'email', 'address', 'city', 'state', 'postal_code',
        'country', 'blood_group', 'marital_status',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship',
        'user_id', 'patient_number', 'relationship',
    ];

    protected $appends = ['age', 'birth_date', 'profile_image_url', 'current_date'];

    protected $casts = [
        'date_of_birth' => 'date', // Ensures Carbon instance
    ];

    public function prescriptions()
    {
        return $this->hasMany(Prescription::class)->orderBy('created_at', 'desc');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class);
    }

    public function medicalHistory(): HasMany
    {
        return $this->hasMany(PatientMedicalHistory::class);
    }

    public function dischargeSummaries(): HasMany
    {
        return $this->hasMany(DischargeSummary::class);
    }

    public function vitals(): HasMany
    {
        return $this->hasMany(Vital::class)->latest();
    }

    /**
     * Finds patients by mobile number, however it is written (+880, spaces,
     * dashes or Bangla digits), or by name. Too short a term matches nobody.
     *
     * @param  Builder<Patient>  $query
     */
    public function scopeMatching(Builder $query, string $term): void
    {
        $term = trim(strtr($term, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range('0', '9'))));

        if (preg_match('/^[\d\s()+-]+$/', $term) === 1) {
            $digits = (string) preg_replace('/\D/', '', $term);
            $number = (string) preg_replace('/^(?:(?:00)?880|0)/', '', $digits);

            if (strlen($digits) < 4 || $number === '') {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->whereRaw("REPLACE(REPLACE(phone, ' ', ''), '-', '') LIKE ?", ["%{$number}%"]);

            return;
        }

        if (mb_strlen($term) < 3) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%');
    }

    // Accessor: get age in years
    public function getAgeAttribute()
    {
        return $this->date_of_birth ? $this->date_of_birth->diff(Carbon::now()) : null;
    }

    // Accessor: get Date Of Birth in years
    public function getBirthDateAttribute()
    {
        return $this->date_of_birth ? $this->date_of_birth->format('Y-m-d') : null;
    }

    public function vital()
    {
        return $this->hasOne(Vital::class, 'patient_id')->whereDate('created_at', Carbon::today());
    }

    // ✅ Tell Laravel to use uuid instead of id for route binding
    public function getRouteKeyName()
    {
        return 'uuid';
    }

    protected static function booted()
    {
        static::creating(function ($assistant) {
            if (empty($assistant->uuid)) {
                $assistant->uuid = (string) Str::uuid();
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function latestVital()
    {
        return $this->hasOne(Vital::class)->latest();
    }

    public function profile_image()
    {
        return $this->morphOne(Image::class, 'imageable');
    }

    public function getProfileImageUrlAttribute()
    {
        return $this->profile_image
            ? asset('storage/'.$this->profile_image->path)
            : asset('images/patient.png');
    }

    public function getCurrentDateAttribute()
    {
        return Carbon::today()->format('d-M-Y');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function appointment()
    {
        return $this->hasOne(Appointment::class, 'patient_id')->whereDate('appointment_date', Carbon::today())
            ->where('status', '!=', 'completed');
    }

    public function prescriptionMedicines()
    {
        return $this->hasManyThrough(
            PrescriptionMedicine::class,
            Prescription::class,
            'patient_id',       // FK on prescriptions
            'prescription_id',  // FK on prescription_medicines
            'id',
            'id'
        );
    }

    public function medications()
    {
        return $this->hasMany(PatientMedication::class, 'patient_id');
    }

    public function medicationSchedules()
    {
        return $this->hasMany(MedicationSchedule::class, 'patient_id');
    }

    public function medicationLogs()
    {
        return $this->hasMany(MedicationLog::class, 'patient_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(PatientChild::class);
    }

    public function backups(): HasMany
    {
        return $this->hasMany(PatientBackup::class);
    }

    public function vaccinationRecords()
    {
        return $this->hasMany(VaccinationRecord::class, 'patient_id');
    }
}
