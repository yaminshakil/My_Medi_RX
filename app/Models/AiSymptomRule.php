<?php

namespace App\Models;

use Database\Factories\AiSymptomRuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** What the chatbot must advise when someone names these symptoms. */
class AiSymptomRule extends Model
{
    /** @use HasFactory<AiSymptomRuleFactory> */
    use HasFactory;

    /** From the most to the least urgent. */
    public const URGENCIES = ['emergency', 'urgent', 'see_doctor', 'self_care'];

    protected $fillable = ['name', 'symptoms', 'min_matches', 'urgency', 'advice', 'advice_bn', 'specialty', 'is_active'];

    protected function casts(): array
    {
        return ['symptoms' => 'array', 'min_matches' => 'integer', 'is_active' => 'boolean'];
    }
}
