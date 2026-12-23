<?php

namespace App\Models;

use App\Modules\BloodBank\Models\StorageUnit as BloodBankStorageUnit;
use App\Services\Admin\Staff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Hospital extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'hospital_name',
        'hospital_type_id',
        'address',
        'thana_id',
        'district_id',
        'division_id',
        'hospital_description',
        'hospital_url',
        'email',
        'mobile_number',
        'emergency_contact',
        'phone_number',
        'hospital_logo',
        'banner_url',
        'banner_crop_data',
        'sort_order',
        'status',
        'latitude',
        'longitude',
        'registration_no',
        'service_time',
        'organization_notice',
        'verification_status',
        'verified_at',
        'verified_by',
        'verification_note',
        'created_by',
        'updated_by',
    ];

    protected $dates = ['deleted_at'];

    protected $casts = [
        'banner_crop_data' => 'array',
        'verified_at'      => 'datetime',
    ];

    protected $appends = ['logo_image_url'];

    public function doctors()
    {
        return $this->belongsToMany(User::class, 'doctor_chambers')
            ->withTimestamps();
    }

    // public function services()
    // {
    //     return $this->hasMany(DiagnosticService::class);
    // }

    // public function ratings()
    // {
    //     return $this->hasMany(DiagnosticRating::class);
    // }

    // ✅ Tell Laravel to use uuid instead of id for route binding
    public function getRouteKeyName()
    {
        return 'uuid';
    }

    protected static function booted()
    {
        static::creating(function ($hospital) {
            if (empty($hospital->uuid)) {
                $hospital->uuid = (string) Str::uuid();
            }
        });
    }

    public function isApproved(): bool
    {
        return $this->verification_status === 'approved';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function chambers(): HasMany
    {
        return $this->hasMany(DoctorChamber::class, 'hospital_id');
    }

    public function getLogoImageUrlAttribute()
    {
        return $this->hospital_logo ? asset('storage/'.$this->hospital_logo) : null;
    }

    public function getBannerUrlAttribute()
    {
        $bannerUrl = $this->getRawOriginal('banner_url');

        return $bannerUrl ? asset('storage/'.$bannerUrl) : null;
    }

    public function hospitalType(): BelongsTo
    {
        return $this->belongsTo(HospitalType::class);
    }

    /** Checked by an administrator and not switched off. */
    public function scopeApproved(Builder $query): void
    {
        $query->where('verification_status', 'approved')->where('status', 1);
    }

    public function isManagedBy(User $user): bool
    {
        return (int) $this->created_by === $user->id
            || $user->workplace()?->id === $this->id
            || Staff::can($user, 'staff.facilities.verify');
    }

    public function isOpenTo(User $user): bool
    {
        return ($this->verification_status === 'approved' && (int) $this->status === 1) || $this->isManagedBy($user);
    }

    public function verificationDocuments(): HasMany
    {
        return $this->hasMany(HospitalVerificationDocument::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function bloodBankStorageUnits(): HasMany
    {
        return $this->hasMany(BloodBankStorageUnit::class, 'hospital_id');
    }
}
