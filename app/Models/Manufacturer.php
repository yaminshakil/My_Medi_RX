<?php

namespace App\Models;

use App\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Manufacturer extends Model
{
    use HasFactory;
    use HasTranslations;
    use SoftDeletes;

    protected $fillable = [
        'company_name',
        'is_active',
        'created_by',
        'updated_by',
        'doctor_id',
    ];

    public function medicine()
    {
        return $this->hasMany(Medicine::class);
    }
}
