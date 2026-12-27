<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Auth\RoleService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    protected $roleService;

    public function __construct(RoleService $roleService)
    {
        $this->roleService = $roleService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $recordsPerPage = Setting::getValue('records_per_page', 10); // default 10
        $perPage = $request->input('per_page', $recordsPerPage);
        $search = null;

        if ($request->filled('search')) {
            $search = $request->search;
        }

        $roles = $this->roleService->all($search, $perPage);

        return Inertia::render('Admin/Roles/index', [
            'roles'   => $roles,
            'filters' => $request->only(['search', 'per_page']),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $role = $this->roleService->find($id);
        abort_if($role === null, 404);

        return Inertia::render('Admin/Roles/edit', [
            'role'             => $role,
            'rolePermissions'  => $role->permissions->pluck('name')->intersect($this->permissionNames($role))->values(),
            'permissions'      => $this->permissionNames($role),
            'permissionLabels' => config('staff.permissions'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $role = $this->roleService->find($id);
        abort_if($role === null, 404);

        $data = $request->validate([
            'permissions'   => ['required', 'array'],
            'permissions.*' => ['string', Rule::in($this->permissionNames($role))],
        ]);

        // The site depends on the name, so only what the role may do can change.
        $this->roleService->update([...$data, 'name' => $role->name], $id);

        return redirect()->route('roles.index')->with(['success' => 'Role Updated Successfully']);
    }

    /**
     * What this role can be given: the admin pages are for the Admin role alone.
     *
     * @return Collection<int, string>
     */
    private function permissionNames(Role $role): Collection
    {
        return Permission::query()->where('guard_name', 'web')->orderBy('id')->pluck('name')
            ->when($role->name !== 'Admin', fn (Collection $names): Collection => $names->diff([...array_keys(config('staff.permissions')), 'users.menu', 'roles.menu', 'permissions.menu'])->values());
    }
}
