<?php

declare(strict_types=1);

namespace Modules\Permissions\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Permissions\Http\Resources\PermissionResource;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionController extends Controller
{
    /**
     * Display a listing of permissions.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Role::class);
        // Permissions are a small, fixed set seeded by migration, so there is
        // nothing to page through; roles can grow and are paged with links.
        $permissions = Permission::orderBy('name')->get(['id', 'name', 'guard_name']);
        $roles = Role::with('permissions')
            ->withCount('users')
            ->orderBy('name')
            ->paginate(20);

        if ($request->wantsJson()) {
            return PermissionResource::collection($permissions);
        }

        return Inertia::render('Permissions/Index', [
            'permissions' => $permissions,
            'roles' => $roles->items(),
            'rolesPagination' => [
                'links' => $roles->linkCollection()->toArray(),
                'current_page' => $roles->currentPage(),
                'last_page' => $roles->lastPage(),
            ],
            'can' => ['manageRoles' => $request->user()->can('create', Role::class)],
        ]);
    }
}
