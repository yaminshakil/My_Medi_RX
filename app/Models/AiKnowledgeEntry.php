<?php

namespace App\Models;

use Database\Factories\AiKnowledgeEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Reference text the chatbot answers from when a question contains one of the keywords. */
class AiKnowledgeEntry extends Model
{
    /** @use HasFactory<AiKnowledgeEntryFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['title', 'category', 'keywords', 'content', 'is_active'];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'is_active' => 'boolean'];
    }
}
