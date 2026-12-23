<?php

namespace App\Models;

use Database\Factories\HospitalStaffFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Links a receptionist's or nurse's account to the hospital they work for. The role says which job it is. */
class HospitalStaff extends Model
{
    /** @use HasFactory<HospitalStaffFactory> */
    use HasFactory;

    public const JOBS = ['Receptionist', 'Nurse'];

    protected $table = 'hospital_staff';

    protected $fillable = ['hospital_id', 'user_id', 'created_by'];

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
