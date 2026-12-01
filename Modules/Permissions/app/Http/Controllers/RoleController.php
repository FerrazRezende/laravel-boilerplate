<?php

declare(strict_types=1);

namespace Modules\Permissions\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Permissions\Http\Requests\StoreRoleRequest;
use Modules\Permissions\Http\Requests\SyncRolePermissionsRequest;
use Modules\Permissions\Http\Requests\UpdateRoleRequest;
use Modules\Permissions\Http\Resources\RoleResource;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Show the form for creating a new role.
     */
    public function create(Request $request)
    {
        Gate::authorize('create', Role::class);

        return Inertia::render('Roles/Form', [
            'allPermissions' => Permission::orderBy('name')->get(['id', 'name', 'guard_name']),
        ]);
    }

    /**
     * Show the form for editing the specified role.
     */
    public function edit(Request $request, Role $role)
    {
        Gate::authorize('update', $role);
        $role->load('permissions');

        return Inertia::render('Roles/Form', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                ])->toArray(),
            ],
            'allPermissions' => Permission::orderBy('name')->get(['id', 'name', 'guard_name']),
        ]);
    }

    /**
     * Store a newly created role.
     */
    public function store(StoreRoleRequest $request)
    {
        $role = DB::transaction(function () use ($request) {
            $role = Role::create([
                'name' => $request->validated('name'),
                'guard_name' => 'web',
            ]);

            $permissions = $request->input('permissions', []);
            if (! empty($permissions)) {
                $role->syncPermissions($permissions);
            }

            return $role;
        });

        if ($request->wantsJson()) {
            return new RoleResource($role->load('permissions'));
        }

        return redirect()->route('system.permissions.index')->with('success', __('Role created successfully'));
    }

    /**
     * Update the specified role.
     */
    public function update(UpdateRoleRequest $request, Role $role)
    {
        DB::transaction(function () use ($request, $role) {
            $role->update([
                'name' => $request->validated('name'),
            ]);

            // An omitted `permissions` key means "leave them alone"; an empty
            // array is an explicit request to clear them.
            if ($request->has('permissions')) {
                $role->syncPermissions($request->input('permissions', []));
            }
        });

        if ($request->wantsJson()) {
            return new RoleResource($role->load('permissions'));
        }

        return redirect()->route('system.permissions.index')->with('success', __('Role updated successfully'));
    }

    /**
     * Sync permissions for the specified role.
     */
    public function syncPermissions(SyncRolePermissionsRequest $request, Role $role)
    {
        DB::transaction(fn () => $role->syncPermissions($request->validated('permissions', [])));

        if ($request->wantsJson()) {
            return new RoleResource($role->load('permissions'));
        }

        return redirect()->back()->with('success', __('Permissions synced successfully'));
    }

    /**
     * Remove the specified role.
     */
    public function destroy(Request $request, Role $role)
    {
        Gate::authorize('delete', $role);
        // Check if role has users
        if ($role->users()->exists()) {
            $message = __('Cannot delete role that is assigned to users');

            if ($request->wantsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()->back()->withErrors(['error' => $message]);
        }

        $role->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => __('Role deleted successfully')]);
        }

        return redirect()->back()->with('success', __('Role deleted successfully'));
    }
}
