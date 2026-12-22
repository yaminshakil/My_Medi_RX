<?php

namespace App\Modules\BloodBank\Models;

use App\Modules\BloodBank\Models\Concerns\BelongsToOwnHospital;
use Illuminate\Database\Eloquent\Model;

class Physician extends Model
{
    use BelongsToOwnHospital;

    protected $table = 'bb_physicians';

    protected $fillable = ['hospital_id', 'user_id', 'name', 'license_no', 'department', 'phone', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
