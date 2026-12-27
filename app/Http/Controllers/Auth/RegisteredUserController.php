<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserRegisteredNotification;
use App\Rules\BmdcNumber;
use App\Services\Admin\Staff;
use App\Services\Patients\PatientAccountService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Messages that say what went wrong and how to fix it.
     *
     * @var array<string, string>
     */
    public const MESSAGES = [
        'first_name.required'            => 'Please enter your first name.',
        'last_name.required'             => 'Please enter your last name.',
        'email.required'                 => 'Please enter your email address.',
        'email.email'                    => 'Please enter a valid email address, for example name@example.com.',
        'email.unique'                   => 'An account with this email address already exists. Please log in or reset your password.',
        'password.required'              => 'Please create a password.',
        'password_confirmation.required' => 'Please enter your password again to confirm it.',
        'password_confirmation.same'     => 'The passwords do not match. Please enter the same password in both fields.',
        'registration_type.required'     => 'Please choose an account type.',
        'registration_type.in'           => 'Please choose one of the listed account types.',
        'bmdc_number.required'           => 'Please enter your BMDC registration number. It is required for doctor accounts.',
        'bmdc_number.unique'             => 'This BMDC registration number is already registered. If it is yours, please contact support.',
    ];

    /**
     * Show the registration page.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register', [
            'roles' => Role::where('guard_name', 'web')
                ->where('name', '!=', 'Admin')
                ->orderBy('name')
                ->get()
                ->map(fn ($role) => [
                    'value' => $role->name,
                    'label' => $role->name === 'Patient' ? 'User or Patient' : $role->name,
                ])
                ->values(),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request, PatientAccountService $patientAccounts): RedirectResponse
    {
        $request->merge([
            'email'       => is_string($request->input('email')) ? strtolower(trim($request->input('email'))) : $request->input('email'),
            'bmdc_number' => BmdcNumber::normalize($request->input('bmdc_number')),
        ]);

        $request->validate([
            'first_name'            => ['required', 'string', 'max:255'],
            'last_name'             => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password'              => ['required', Rules\Password::defaults()],
            'password_confirmation' => ['required', 'same:password'],
            'registration_type'     => ['required', 'string', 'in:Patient,Doctor,Pharmacy,Hospital'],
            'bmdc_number'           => [
                'exclude_unless:registration_type,Doctor',
                'required',
                'string',
                new BmdcNumber,
                'unique:doctors,registration_no,NULL,id,deleted_at,NULL',
            ],
        ], self::MESSAGES);

        $user = User::create([
            'first_name' => $request->first_name,
            'last_name'  => $request->last_name,
            'email'      => $request->email,
            'password'   => Hash::make($request->password),
        ]);

        $role = Role::where('name', $request->registration_type)
            ->where('guard_name', 'web')
            ->firstOrFail();
        $user->syncRoles([$role]);
        $patientAccounts->open($user);

        // Doctor registration
        if ($request['registration_type'] === 'Doctor') {
            $doctor = Doctor::create([
                'user_id'         => $user->id,
                'registration_no' => $request['bmdc_number'],
            ]);
        }

        // Telling the administrators must not stand in the way of the new account.
        rescue(fn () => Notification::send(Staff::whoCan('staff.users.view'), new UserRegisteredNotification($user)));

        event(new Registered($user));

        Auth::guard('web')->login($user);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
