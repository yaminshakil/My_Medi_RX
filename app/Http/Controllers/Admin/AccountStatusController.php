<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\AuditTrail;
use App\Services\Admin\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Suspends an account, for a time or until further notice, and opens it again.
 */
class AccountStatusController extends Controller
{
    public function __invoke(Request $request, int $id): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
            'reason' => ['nullable', 'required_if:status,suspended', 'string', 'max:500'],
            'until'  => ['nullable', 'date', 'after:now', 'before:+5 years'],
        ], [
            'reason.required_if' => 'Write why the account is suspended.',
            'until.after'        => 'Choose a time that is still to come.',
        ]);

        abort_if($user->is($request->user()), 403, 'You cannot suspend your own account.');
        abort_if(Staff::isStaff($user) && ! Staff::isAdmin($request->user()), 403, 'Only an administrator can do this to a staff account.');

        $isSuspended = $data['status'] === 'suspended';
        $user->update([
            'status'            => $data['status'],
            'suspension_reason' => $isSuspended ? $data['reason'] : null,
            'suspended_until'   => $isSuspended ? ($data['until'] ?? null) : null,
        ]);
        // The doctor list has a switch of its own that must agree.
        $user->doctor?->update(['active' => ! $isSuspended]);

        AuditTrail::describe($isSuspended ? "{$user->name} was suspended" : "{$user->name} was reactivated", $user);

        return back()->with('success', $isSuspended ? 'Account suspended. It is signed out everywhere.' : 'Account is active again.');
    }
}
