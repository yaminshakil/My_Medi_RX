<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DoctorEducation extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'doctor_educations'; // 👈 important

    protected $fillable = [
        'doctor_id',
        'degree',
        'institute',
        'year',
        'country',
    ];

    public function doctor()
    {
        return $this->belongsTo(Doctor::class);
    }
}
