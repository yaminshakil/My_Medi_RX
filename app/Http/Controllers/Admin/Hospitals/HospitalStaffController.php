<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\HospitalStaff;
use App\Models\User;
use App\Notifications\HospitalStaffInvited;
use App\Rules\FreeMobile;
use App\Services\Hospitals\CurrentHospital;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/** The hospital's own receptionists and nurses, each with their own sign-in. */
class HospitalStaffController extends Controller
{
    public function __construct(private readonly CurrentHospital $currentHospital) {}

    public function index(Request $request): Response
    {
        $hospital = $this->currentHospital->fromRequest($request);

        return Inertia::render('Admin/Hospitals/Staff/Index', [
            'hospital'  => $hospital?->only(['id', 'hospital_name']),
            'hospitals' => $this->currentHospital->choices($request->user()),
            'staff'     => $hospital
                ? HospitalStaff::query()->where('hospital_id', $hospital->id)->whereHas('user')->with('user.roles')->get()
                    ->map(fn (HospitalStaff $member): array => [
                        'id'     => $member->id,
                        'name'   => $member->user->name,
                        'email'  => $member->user->email,
                        'mobile' => $member->user->mobile,
                        'job'    => $member->user->roles->pluck('name')->intersect(HospitalStaff::JOBS)->first(),
                        // Choosing the password also confirms the email address.
                        'invited' => $member->user->email_verified_at === null,
                    ])->sortBy('name')->values()
                : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hospital = $this->hospital($request);
        $request->merge(['mobile' => FreeMobile::clean($request->input('mobile')), 'email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name'   => ['required', 'string', 'max:255'],
            'email'  => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'mobile' => ['nullable', 'string', new FreeMobile],
            'job'    => ['required', Rule::in(HospitalStaff::JOBS)],
        ], ['email.unique' => 'An account with this email already exists. Use another email address for this person.']);

        $user = DB::transaction(function () use ($hospital, $data, $request): User {
            $user = User::query()->create([
                'name'     => $data['name'],
                'email'    => $data['email'],
                'mobile'   => $data['mobile'] ?? null,
                'password' => Str::password(40),
            ]);
            $user->syncRoles([Role::findOrCreate($data['job'], 'web')]);
            HospitalStaff::query()->create(['hospital_id' => $hospital->id, 'user_id' => $user->id, 'created_by' => $request->user()->id]);

            return $user;
        });
        $this->sendInvitation($hospital, $user);

        return back()->with('success', "{$user->name} is added. An email to choose a password is on its way to {$user->email}.");
    }

    public function update(Request $request, int $member): RedirectResponse
    {
        $user = $this->member($this->hospital($request), $member)->user;
        $data = $request->validate(['job' => ['required', Rule::in(HospitalStaff::JOBS)]]);
        $user->syncRoles([Role::findOrCreate($data['job'], 'web')]);

        return back()->with('success', "{$user->name} now works as {$data['job']}.");
    }

    public function invite(Request $request, int $member): RedirectResponse
    {
        $hospital = $this->hospital($request);
        $user = $this->member($hospital, $member)->user;
        abort_unless($user->email_verified_at === null, 404);
        $this->sendInvitation($hospital, $user);

        return back()->with('success', "A new invitation is on its way to {$user->email}.");
    }

    /** The account closes at once; what the person recorded keeps their name. */
    public function destroy(Request $request, int $member): RedirectResponse
    {
        $member = $this->member($this->hospital($request), $member);
        $user = $member->user;

        DB::transaction(function () use ($member, $user): void {
            $member->delete();
            $user->delete();
        });

        return back()->with('success', "{$user->name} can no longer sign in.");
    }

    /** Sent after the response, so a slow or broken mail server does not block the page. */
    private function sendInvitation(Hospital $hospital, User $user): void
    {
        defer(fn () => rescue(fn () => $user->notify(new HospitalStaffInvited($hospital, Password::broker()->createToken($user)))));
    }

    private function hospital(Request $request): Hospital
    {
        return $this->currentHospital->fromRequest($request) ?? abort(404);
    }

    private function member(Hospital $hospital, int $id): HospitalStaff
    {
        return HospitalStaff::query()->where('hospital_id', $hospital->id)->whereHas('user')->with('user')->findOrFail($id);
    }
}
