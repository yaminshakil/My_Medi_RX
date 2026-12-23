<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CreateUserRequest;
use App\Http\Requests\Auth\UpdateUserRequest;
use App\Models\Setting;
use App\Models\User;
use App\Services\Admin\Staff;
use App\Services\Auth\UserService;
use App\Services\Doctors\DoctorAnalyticsService;
use App\Services\Doctors\DoctorReportExporter;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    protected $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $recordsPerPage = Setting::getValue('records_per_page', 10);
        $perPage = $request->input('per_page', $recordsPerPage);
        $search = null;
        $role = null;

        if ($request->filled('search')) {
            $search = $request->search;
        }

        if ($request->filled('role')) {
            $role = $request->role;
        }

        $status = in_array($request->input('status'), ['active', 'inactive', 'suspended'], true) ? $request->input('status') : null;

        $users = $this->userService->paginate($search, $perPage, $role, $status);

        return Inertia::render('Admin/Users/index', [
            'users'   => $users,
            'roles'   => Role::select('id', 'name')->where('guard_name', 'web')->orderBy('name')->get(),
            'filters' => $request->only(['search', 'per_page', 'role', 'status']),
            'can'     => $this->abilities($request->user()),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Admin/Users/create', [
            'roles' => Role::query()->where('guard_name', 'web')->get(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateUserRequest $request)
    {
        $data = $request->safe()->except('password_confirmation');

        $user = $this->userService->create($data);

        event(new Registered($user));

        return redirect()->route('users.index')->with(['success' => 'User Created Successfully']);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, int $id, DoctorAnalyticsService $analytics): Response
    {
        $user = $this->userService->find($id);
        abort_if($user === null, 404);
        $user->load([
            'roles',
            'doctor',
        ]);

        return Inertia::render('Admin/Users/show', [
            'user'    => $user,
            'can'     => $this->abilities($request->user()),
            'account' => ['status' => $user->currentStatus(), 'reason' => $user->suspension_reason, 'until' => $user->suspended_until?->toIso8601String()],
            // It names patients, so support staff do not see it.
            'doctorAnalytics' => $user->hasRole('Doctor') && $request->user()->can('users.menu') ? $analytics->dashboard($user) : null,
        ]);
    }

    /**
     * @return array{manage: bool, edit: bool, suspend: bool}
     */
    private function abilities(User $user): array
    {
        return ['manage' => $user->can('users.menu'), 'edit' => $user->can('staff.users.manage'), 'suspend' => $user->can('staff.users.suspend')];
    }

    public function exportDoctorAnalytics(int $id, string $format, DoctorReportExporter $exporter): HttpResponse|StreamedResponse
    {
        $user = $this->userService->find($id);
        abort_unless($user?->hasRole('Doctor'), 404);
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);

        return $exporter->download($user, $format);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $user = $this->userService->find($id);
        $this->guard($user);

        return Inertia::render('Admin/Users/edit', [
            'user'      => $user,
            'userRoles' => $user->roles()->pluck('name'),
            // Roles and passwords are for administrators.
            'roles' => Staff::isAdmin(auth()->user()) ? Role::query()->where('guard_name', 'web')->get() : null,
        ]);
    }

    private function guard(User $target): void
    {
        abort_unless(Staff::mayManage(auth()->user(), $target), 403, 'Only an administrator can change a staff account.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserRequest $request, User $user)
    {
        $this->guard($user);
        $data = $request->safe()->except('password_confirmation');

        if (! Staff::isAdmin($request->user())) {
            $data = [...Arr::except($data, 'password'), 'roles' => $user->roles()->pluck('name')->all()];
        } elseif (! in_array('Admin', $data['roles'], true) && Staff::isLastAdmin($user)) {
            return back()->withErrors(['roles' => 'This is the only administrator. Give someone else the Admin role first.']);
        }

        $user = $this->userService->update($data, $user);

        return redirect()->route('users.index')->with(['success' => 'User Updated Successfully']);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        if ((int) $id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account here.');
        }

        $user = $this->userService->find((int) $id);
        $this->guard($user);

        if (Staff::isLastAdmin($user)) {
            return back()->with('error', 'This is the only administrator, so the account cannot be deleted.');
        }

        $this->userService->delete($id);

        return redirect()->route('users.index')->with(['success' => 'User Deleted Successfully']);
    }
}
