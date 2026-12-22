<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiKnowledgeEntry;
use App\Models\AiSymptomRule;
use App\Services\Admin\AuditTrail;
use App\Services\AiAssistant\ChatbotKnowledge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the health chatbot knows, what it advises for certain symptoms, and how it talks.
 */
class ChatbotKnowledgeController extends Controller
{
    public function __construct(private readonly ChatbotKnowledge $knowledge) {}

    public function index(): Response
    {
        return Inertia::render('Admin/ChatbotKnowledge', [
            'entries'   => AiKnowledgeEntry::query()->orderBy('title')->get(['id', 'title', 'category', 'keywords', 'content', 'is_active']),
            'rules'     => AiSymptomRule::query()->orderBy('name')->get(['id', 'name', 'symptoms', 'min_matches', 'urgency', 'advice', 'advice_bn', 'specialty', 'is_active']),
            'behaviour' => $this->knowledge->behaviour(),
            'options'   => ['tones' => ChatbotKnowledge::TONES, 'lengths' => ChatbotKnowledge::LENGTHS, 'urgencies' => AiSymptomRule::URGENCIES],
            'aiReady'   => filled(config('openai.api_key')),
        ]);
    }

    public function tryQuestion(Request $request): JsonResponse
    {
        $message = $request->validate(['message' => ['required', 'string', 'max:1000']])['message'];

        return response()->json([
            'rules'   => $this->knowledge->rulesFor($message)->map->only(['id', 'name', 'urgency']),
            'entries' => $this->knowledge->entriesFor($message)->map->only(['id', 'title']),
            'answer'  => $this->knowledge->answer($message),
        ]);
    }

    public function saveBehaviour(Request $request): RedirectResponse
    {
        $this->knowledge->saveBehaviour($request->validate([
            'enabled'      => ['required', 'boolean'],
            'tone'         => ['required', Rule::in(ChatbotKnowledge::TONES)],
            'length'       => ['required', Rule::in(ChatbotKnowledge::LENGTHS)],
            'instructions' => ['nullable', 'string', 'max:4000'],
        ]));

        return back()->with('success', 'Chatbot behaviour saved.');
    }

    public function storeEntry(Request $request): RedirectResponse
    {
        AuditTrail::describe('Chatbot information added', AiKnowledgeEntry::query()->create($this->entry($request)));

        return back()->with('success', 'Information added.');
    }

    public function updateEntry(Request $request, AiKnowledgeEntry $entry): RedirectResponse
    {
        $entry->update($this->entry($request));

        return back()->with('success', 'Information saved.');
    }

    public function destroyEntry(AiKnowledgeEntry $entry): RedirectResponse
    {
        $entry->delete();

        return back()->with('success', 'Information deleted.');
    }

    public function storeRule(Request $request): RedirectResponse
    {
        AuditTrail::describe('Chatbot symptom advice added', AiSymptomRule::query()->create($this->rule($request)));

        return back()->with('success', 'Symptom advice added.');
    }

    public function updateRule(Request $request, AiSymptomRule $rule): RedirectResponse
    {
        $rule->update($this->rule($request));

        return back()->with('success', 'Symptom advice saved.');
    }

    public function destroyRule(AiSymptomRule $rule): RedirectResponse
    {
        $rule->delete();

        return back()->with('success', 'Symptom advice deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(Request $request): array
    {
        return $request->validate([
            'title'      => ['required', 'string', 'max:150'],
            'category'   => ['nullable', 'string', 'max:60'],
            'keywords'   => ['required', 'array', 'min:1', 'max:40'],
            'keywords.*' => ['required', 'string', 'min:2', 'max:60'],
            'content'    => ['required', 'string', 'max:10000'],
            'is_active'  => ['required', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(Request $request): array
    {
        return $request->validate([
            'name'        => ['required', 'string', 'max:150'],
            'symptoms'    => ['required', 'array', 'min:1', 'max:40'],
            'symptoms.*'  => ['required', 'string', 'min:2', 'max:60'],
            'min_matches' => ['required', 'integer', 'min:1', 'max:10'],
            'urgency'     => ['required', Rule::in(AiSymptomRule::URGENCIES)],
            'advice'      => ['required', 'string', 'max:3000'],
            'advice_bn'   => ['nullable', 'string', 'max:3000'],
            'specialty'   => ['nullable', 'string', 'max:100'],
            'is_active'   => ['required', 'boolean'],
        ]);
    }
}
