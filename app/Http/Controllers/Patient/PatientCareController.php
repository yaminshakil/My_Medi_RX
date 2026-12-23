<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\AiAssistant\ChatbotKnowledge;
use App\Services\Patients\PrescriptionOcrService;
use App\Services\WebPush\WebPushService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The patient's health pages. Each loads its data after opening.
 */
class PatientCareController extends Controller
{
    public function medicines(Request $request, PrescriptionOcrService $reader, WebPushService $push): Response
    {
        return $this->page($request, 'Medicines', [
            'photoReading' => $reader->isConfigured(),
            'pushKey'      => $push->isConfigured() ? config('services.web_push.public_key') : null,
        ]);
    }

    public function vaccinations(Request $request): Response
    {
        return $this->page($request, 'Vaccinations');
    }

    public function assistant(Request $request, ChatbotKnowledge $knowledge): Response
    {
        return $this->page($request, 'Assistant', ['available' => $knowledge->isAvailable()]);
    }

    public function nearby(Request $request): Response
    {
        return $this->page($request, 'Nearby');
    }

    public function records(Request $request): Response
    {
        return $this->page($request, 'Records');
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(Request $request, string $page, array $props = []): Response
    {
        return Inertia::render("Patient/{$page}/Index", [
            'hasProfile' => Patient::query()->where('user_id', $request->user()->id)->exists(),
            ...$props,
        ]);
    }
}
