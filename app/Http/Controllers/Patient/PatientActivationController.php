<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\User;
use App\Services\Patients\PatientActivationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page behind the private link a doctor gives to a new patient.
 */
class PatientActivationController extends Controller
{
    public function __construct(private readonly PatientActivationService $activation) {}

    public function show(Request $request, Patient $patient): Response|RedirectResponse
    {
        if ($patient->user_id !== null) {
            return redirect()->route($request->user() ? 'dashboard' : 'login')
                ->with('status', 'This account is already open. Please sign in.');
        }

        return Inertia::render('Auth/ActivatePatient', [
            'name'   => $patient->name,
            'number' => $patient->patient_number,
            'email'  => $patient->email,
            'mode'   => $this->mode($request->user()),
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null) {
            abort_unless($this->mode($user) === 'link', 403, 'Sign out first, or open the link on the patient\'s phone.');
            $this->activation->linkTo($patient, $user);

            return redirect()->route('dashboard');
        }

        $request->merge(['email' => strtolower(trim($request->string('email')->toString()))]);
        $data = $request->validate([
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'email.unique' => 'An account with this email already exists. Sign in with it, then open this link again.',
        ]);
        Auth::guard('web')->login($this->activation->createAccount($patient, $data['email'], $data['password']));
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    private function mode(?User $user): string
    {
        if ($user === null) {
            return 'create';
        }

        return $user->hasRole('Patient') && ($user->patient?->isUntouched() ?? true) ? 'link' : 'other';
    }
}
