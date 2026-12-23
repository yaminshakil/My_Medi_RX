<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Doctor extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'phone',
        'registration_no',
        'gender',
        'dob',
        'specialization',
        'working_institute',
        'designation',
        'qualification',
        'experience_years',
        'bio',
        'social',
        'active',
        'featured',
    ];

    // The approval is an administrator's decision, so forms cannot fill it in.
    public const VERIFICATION_STATUSES = ['pending', 'approved', 'rejected'];

    protected $hidden = ['signature_path', 'live'];

    protected $casts = [
        'social'   => 'array', // automatically cast JSON to array
        'active'   => 'boolean',
        'featured' => 'boolean',

        'verified_at' => 'datetime',
    ];

    // ✅ Scope for active Doctor
    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    // ✅ Scope for active Doctor
    public function scopeFeatured($query)
    {
        return $query->where('featured', true);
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

        // The approval was for the old BMDC number.
        static::updating(function (Doctor $doctor): void {
            if ($doctor->isDirty('registration_no') && ! $doctor->isDirty('verification_status') && ! request()->user()?->roles->contains('name', 'Admin')) {
                $doctor->forceFill(['verification_status' => 'pending', 'verified_by' => null, 'verified_at' => null]);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isApproved(): bool
    {
        return $this->verification_status === 'approved';
    }

    public function verificationDocuments(): HasMany
    {
        return $this->hasMany(DoctorVerificationDocument::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function educations()
    {
        return $this->hasMany(DoctorEducation::class);
    }

    public function experiences()
    {
        return $this->hasMany(DoctorExperience::class);
    }

    public function getIsActiveAttribute(): bool
    {
        if (! isset($this->active)) {
            return false;
        }

        return $this->active === true;
    }
}
