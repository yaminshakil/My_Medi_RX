<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecordsUnlocked;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecordsLockController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user()->records_lock && ! EnsureRecordsUnlocked::isUnlocked($request)) {
            return redirect()->guest(route('patient.security.unlock'));
        }

        return Inertia::render('Patient/Security/Index', [
            'locked'  => $request->user()->records_lock,
            'minutes' => EnsureRecordsUnlocked::MINUTES,
        ]);
    }

    public function unlockPage(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->records_lock) {
            return redirect()->route('patient.security.show');
        }

        return Inertia::render('Patient/Security/Unlock');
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
