<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::withCount(['permissions', 'users'])
            ->with('permissions')
            ->orderBy('id')
            ->get();

        $groupedPermissions = Permission::orderBy('module')->orderBy('id')->get()->groupBy('module');

        return view('roles.index', compact('roles', 'groupedPermissions'));
    }

    public function create(): View
    {
        $groupedPermissions = Permission::orderBy('module')->orderBy('id')->get()->groupBy('module');
        return view('roles.form', ['role' => new Role(), 'groupedPermissions' => $groupedPermissions]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:roles,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = Role::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'description' => $data['description'] ?? null,
            'is_system' => false,
        ]);

        $role->permissions()->sync($data['permissions']);

        return redirect()->route('admin.roles.index')
            ->with('success', "Role '{$role->name}' created with " . count($data['permissions']) . ' permissions.');
    }

    public function edit(Role $role): View
    {
        $role->load('permissions');
        $groupedPermissions = Permission::orderBy('module')->orderBy('id')->get()->groupBy('module');

        return view('roles.form', compact('role', 'groupedPermissions'));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:roles,name,' . $role->id],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        if ($role->slug !== 'super-admin') {
            $role->permissions()->sync($data['permissions']);
        }

        return redirect()->route('admin.roles.index')
            ->with('success', "Role '{$role->name}' updated.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->withErrors(['role' => 'System roles cannot be deleted.']);
        }

        if ($role->users()->exists()) {
            return back()->withErrors(['role' => 'Reassign users before deleting this role.']);
        }

        $role->delete();

        return redirect()->route('admin.roles.index')
            ->with('success', 'Role deleted.');
    }
}
