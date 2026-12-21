<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecordsUnlocked;
use App\Services\Security\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecordsLockController extends Controller
{
    public function __construct(private readonly PasskeyService $passkeys) {}

    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user()->records_lock && ! EnsureRecordsUnlocked::isUnlocked($request)) {
            return redirect()->guest(route('patient.security.unlock'));
        }

        return Inertia::render('Patient/Security/Index', [
            'locked'  => $request->user()->records_lock,
            'minutes' => EnsureRecordsUnlocked::MINUTES,
            'devices' => $request->user()->passkeys()->latest('id')->get(['id', 'device_name', 'last_used_at', 'created_at']),
        ]);
    }

    public function unlockPage(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->records_lock) {
            return redirect()->route('patient.security.show');
        }

        return Inertia::render('Patient/Security/Unlock', [
            'hasDevice' => $request->user()->passkeys()->exists(),
        ]);
    }

    public function challenge(Request $request): JsonResponse
    {
        return response()->json([
            'challenge'   => $this->passkeys->challenge($request->session()),
            'site'        => ['id' => $this->passkeys->siteId(), 'name' => config('app.name')],
            'user'        => ['id' => hash('sha256', 'passkey|'.$request->user()->uuid), 'name' => $request->user()->email],
            'algorithms'  => PasskeyService::ALGORITHMS,
            'credentials' => $request->user()->passkeys()->pluck('credential_id'),
        ]);
    }

    /**
     * The password is asked so that nobody else can add their own fingerprint.
     */
    public function storeDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password'           => ['required', 'current_password:web'],
            'credential_id'      => ['required', 'string', 'max:512'],
            'public_key'         => ['required', 'string', 'max:2000'],
            'client_data'        => ['required', 'string', 'max:4000'],
            'authenticator_data' => ['required', 'string', 'max:4000'],
            'device_name'        => ['nullable', 'string', 'max:100'],
        ]);

        $this->passkeys->register($request->user(), $request->session(), $data);
        $this->setLock($request, true);

        return response()->json(['message' => 'Fingerprint or face unlock is on.'], 201);
    }

    public function destroyDevice(Request $request, int $passkey): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
        $request->user()->passkeys()->findOrFail($passkey)->delete();

        return back()->with('success', 'Device removed.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'current_password:web'],
            'locked'   => ['required', 'boolean'],
        ]);

        $this->setLock($request, (bool) $data['locked']);

        return back()->with('success', $data['locked'] ? 'Your health records are locked.' : 'The records lock is off.');
    }

    public function unlockWithDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'credential_id'      => ['required', 'string', 'max:512'],
            'client_data'        => ['required', 'string', 'max:4000'],
            'authenticator_data' => ['required', 'string', 'max:4000'],
            'signature'          => ['required', 'string', 'max:2000'],
        ]);

        $this->passkeys->verify($request->user(), $request->session(), $data);
        EnsureRecordsUnlocked::unlock($request);

        return response()->json(['redirect' => $request->session()->pull('url.intended', route('dashboard'))]);
    }

    public function unlockWithPassword(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
        EnsureRecordsUnlocked::unlock($request);

        return redirect()->intended(route('dashboard'));
    }

    public function lockNow(Request $request): RedirectResponse
    {
        EnsureRecordsUnlocked::lock($request);

        return redirect()->route('dashboard')->with('success', 'Your health records are locked.');
    }

    private function setLock(Request $request, bool $locked): void
    {
        $request->user()->forceFill(['records_lock' => $locked])->save();
        EnsureRecordsUnlocked::unlock($request);
    }
}
