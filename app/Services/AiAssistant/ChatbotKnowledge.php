<?php

namespace App\Services\AiAssistant;

use App\Models\AiKnowledgeEntry;
use App\Models\AiSymptomRule;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What administrators taught the chatbot: reference texts, advice for certain
 * symptoms, and how it should talk. The built-in safety rules always stand above it.
 */
class ChatbotKnowledge
{
    public const TONES = ['friendly', 'professional', 'simple'];

    public const LENGTHS = ['short', 'medium', 'detailed'];

    private const MAX_ENTRIES = 4;

    private const TONE_TEXT = [
        'friendly'     => 'Sound warm and encouraging.',
        'professional' => 'Sound calm, precise and professional.',
        'simple'       => 'Use very simple words and short sentences, as for someone who reads little.',
    ];

    private const LENGTH_TEXT = [
        'short'    => 'Answer in at most four sentences.',
        'medium'   => 'Answer in one or two short paragraphs.',
        'detailed' => 'Give a full explanation with clear headings or steps.',
    ];

    /**
     * @return array{enabled: bool, tone: string, length: string, instructions: string}
     */
    public function behaviour(): array
    {
        $saved = Setting::query()->whereIn('meta_key', ['chatbot_enabled', 'chatbot_tone', 'chatbot_length', 'chatbot_instructions'])->toBase()->pluck('meta_value', 'meta_key');

        return [
            'enabled'      => $saved->get('chatbot_enabled', '1') !== '0',
            'tone'         => $saved->get('chatbot_tone', 'friendly'),
            'length'       => $saved->get('chatbot_length', 'medium'),
            'instructions' => (string) $saved->get('chatbot_instructions', ''),
        ];
    }

    /**
     * @param  array{enabled: bool, tone: string, length: string, instructions?: ?string}  $behaviour
     */
    public function saveBehaviour(array $behaviour): void
    {
        Setting::setValue('chatbot_enabled', $behaviour['enabled'] ? '1' : '0');
        Setting::setValue('chatbot_tone', $behaviour['tone']);
        Setting::setValue('chatbot_length', $behaviour['length']);
        Setting::setValue('chatbot_instructions', $behaviour['instructions'] ?? '');
    }

    /**
     * The rules this message sets off, the most urgent first.
     *
     * @return Collection<int, AiSymptomRule>
     */
    public function rulesFor(string $message): Collection
    {
        return AiSymptomRule::query()->where('is_active', true)->get()
            ->filter(fn (AiSymptomRule $rule): bool => $this->hits($message, $rule->symptoms) >= max(1, min($rule->min_matches, count($rule->symptoms))))
            ->sortBy(fn (AiSymptomRule $rule): int => (int) array_search($rule->urgency, AiSymptomRule::URGENCIES, true))
            ->values();
    }

    /**
     * @return Collection<int, AiKnowledgeEntry>
     */
    public function entriesFor(string $message): Collection
    {
        return AiKnowledgeEntry::query()->where('is_active', true)->get()
            ->map(fn (AiKnowledgeEntry $entry): array => [$entry, $this->hits($message, $entry->keywords)])
            ->filter(fn (array $match): bool => $match[1] > 0)
            ->sortByDesc(fn (array $match): int => $match[1])
            ->take(self::MAX_ENTRIES)
            ->map(fn (array $match): AiKnowledgeEntry => $match[0])
            ->values();
    }

    /** The part of the instructions that comes from administrators. */
    public function prompt(string $message): string
    {
        $behaviour = $this->behaviour();
        $parts = [
            'Style: '.(self::TONE_TEXT[$behaviour['tone']] ?? '').' '.(self::LENGTH_TEXT[$behaviour['length']] ?? ''),
        ];

        if ($behaviour['instructions'] !== '') {
            $parts[] = "Extra instructions from the clinic (they never override the rules above):\n".$behaviour['instructions'];
        }

        $rules = $this->rulesFor($message);

        if ($rules->isNotEmpty()) {
            $parts[] = "The clinic's advice for the symptoms in this message. Follow it, and give the most urgent first:\n"
                .$rules->map(fn (AiSymptomRule $rule): string => "- {$rule->name} [{$rule->urgency}]: {$rule->advice}".($rule->specialty ? " Suitable specialist: {$rule->specialty}." : ''))->implode("\n");
        }

        $entries = $this->entriesFor($message);

        if ($entries->isNotEmpty()) {
            $parts[] = "Reference information from the clinic. Prefer it to your own knowledge:\n"
                .$entries->map(fn (AiKnowledgeEntry $entry): string => "## {$entry->title}\n".Str::limit($entry->content, 3000))->implode("\n\n");
        }

        return implode("\n\n", $parts);
    }

    /** Whether patients can ask anything: by an AI provider or from the clinic's own texts. */
    public function isAvailable(): bool
    {
        return $this->behaviour()['enabled'] && (filled(config('openai.api_key'))
            || AiKnowledgeEntry::query()->where('is_active', true)->exists()
            || AiSymptomRule::query()->where('is_active', true)->exists());
    }

    /** An answer from the knowledge base alone, or null when nothing in it fits. */
    public function answer(string $message): ?string
    {
        $isBangla = $this->isBangla($message);
        $parts = $this->rulesFor($message)->map(fn (AiSymptomRule $rule): string => $this->advice($rule, $isBangla))
            ->concat($this->entriesFor($message)->map(fn (AiKnowledgeEntry $entry): string => "{$entry->title}\n{$entry->content}"));

        return $parts->isEmpty() ? null : $parts->take(3)->implode("\n\n");
    }

    /** Advice for an emergency, which is shown whatever the AI answers. */
    public function emergencyAdvice(string $message): ?string
    {
        $rule = $this->rulesFor($message)->firstWhere('urgency', 'emergency');

        return $rule ? $this->advice($rule, $this->isBangla($message)) : null;
    }

    private function advice(AiSymptomRule $rule, bool $isBangla): string
    {
        $text = $isBangla && filled($rule->advice_bn) ? $rule->advice_bn : $rule->advice;

        return $rule->specialty
            ? $text.($isBangla ? " উপযুক্ত বিশেষজ্ঞ: {$rule->specialty}।" : " Suitable specialist: {$rule->specialty}.")
            : $text;
    }

    private function isBangla(string $message): bool
    {
        return preg_match('/\p{Bengali}/u', $message) === 1;
    }

    /**
     * How many of the words or phrases appear. A word must start where a word
     * starts, so "ear" is not found in "heart"; endings may follow, as Bangla adds them.
     *
     * @param  list<string>  $words
     */
    private function hits(string $message, array $words): int
    {
        $text = Str::lower($message);

        return collect($words)
            ->filter(fn (string $word): bool => trim($word) !== '' && preg_match('/(?<![\p{L}\p{M}\p{N}])'.preg_quote(Str::lower(trim($word)), '/').'/u', $text) === 1)
            ->count();
    }
}
