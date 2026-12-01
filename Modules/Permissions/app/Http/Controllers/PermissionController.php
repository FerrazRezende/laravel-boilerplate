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
        $permissions = Permission::orderBy('name')->paginate(50);
        $roles = Role::with('permissions')
            ->withCount('users')
            ->orderBy('name')
            ->paginate(50);

        if ($request->wantsJson()) {
            return PermissionResource::collection($permissions);
        }

        return Inertia::render('Permissions/Index', [
            'permissions' => $permissions->items(),
            'roles' => $roles->items(),
            'can' => ['manageRoles' => $request->user()->can('create', Role::class)],
        ]);
    }
}
