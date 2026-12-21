<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Passkey extends Model
{
    protected $fillable = ['user_id', 'credential_id', 'public_key', 'sign_count', 'device_name', 'last_used_at'];

    protected $hidden = ['credential_id', 'public_key', 'sign_count'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sign_count'   => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
