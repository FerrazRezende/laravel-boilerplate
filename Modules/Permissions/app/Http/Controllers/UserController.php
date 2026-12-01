<?php

declare(strict_types=1);

namespace Modules\Permissions\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\UserInvitation;
use Modules\Permissions\Http\Requests\StoreUserRequest;
use Modules\Permissions\Http\Requests\SyncDirectPermissionsRequest;
use Modules\Permissions\Http\Requests\UpdateUserRequest;
use Modules\Permissions\Http\Requests\UpdateUserRoleRequest;
use Modules\Permissions\Http\Resources\SystemUserResource;
use Modules\Presence\Services\UserActivityService;
use Modules\Presence\Services\UserStatusService;
use Modules\Profile\Http\Resources\UserProfileResource;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * Display a listing of users.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', User::class);
        $search = $request->input('search');

        $users = User::with('roles', 'permissions')
            ->matching($search)
            ->orderBy('name')
            ->paginate(20);

        // One MGET for the whole page instead of one Redis GET per resource.
        $statuses = app(UserStatusService::class)->getMultipleStatuses($users->pluck('id')->all());
        $users->through(fn (User $user) => $user->setAttribute(
            'presence_status',
            $statuses[$user->id],
        ));

        if ($request->wantsJson()) {
            return SystemUserResource::collection($users);
        }

        return Inertia::render('Users/Index', [
            'users' => SystemUserResource::collection($users)->response()->getData(true),
            'allRoles' => Role::orderBy('name')->get(['id', 'name']),
            'filters' => ['search' => $search],
            'can' => [
                'create' => $request->user()->can('create', User::class),
                'update' => $request->user()->can('update', $request->user()),
                'delete' => $request->user()->can('delete', $request->user()),
                'assignAccess' => $request->user()->can('assignAccess', User::class),
            ],
        ]);
    }

    /**
     * Store a newly created user.
     */
    public function store(StoreUserRequest $request)
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => Hash::make(Str::random(64)),
            'active' => true,
        ]);

        // Assign role if provided
        if ($request->has('role_id')) {
            $user->assignRole($request->validated('role_id'));
        }

        // The password above is random and never shared; the user sets their own
        // through this link. The invitation broker keeps its own expiry instead
        // of borrowing the 60-minute password reset one.
        $this->issueInvitation($user, send: true);

        if ($request->wantsJson()) {
            return new SystemUserResource($user->load('roles', 'permissions'));
        }

        return redirect()->back()->with('success', __('User created successfully'));
    }

    /**
     * Display the specified user (full profile).
     */
    public function show(Request $request, User $user)
    {
        Gate::authorize('view', $user);
        $this->loadUserAccess($user);

        if ($request->wantsJson()) {
            return new UserProfileResource($user);
        }

        return Inertia::render('Users/Show', [
            'user' => (new UserProfileResource($user))->toArray($request),
            'allRoles' => Role::orderBy('name')->get(['id', 'name']),
            'allPermissions' => Permission::orderBy('name')->get(['id', 'name']),
            'can' => ['assignAccess' => $request->user()->can('assignAccess', User::class)],
        ]);
    }

    /**
     * Update the specified user.
     */
    public function update(UpdateUserRequest $request, User $user)
    {
        $attributes = $request->validated();

        if ($request->has('active') && ! $request->boolean('active')) {
            unset($attributes['active']);

            if (! $user->deactivateUnlessLastAdmin($attributes)) {
                return $this->lastAdminResponse($request);
            }
        } else {
            $user->update($attributes);
        }

        if ($request->wantsJson()) {
            return new SystemUserResource($user->load('roles', 'permissions'));
        }

        return redirect()->back()->with('success', __('User updated successfully'));
    }

    /**
     * Update the role for the specified user.
     */
    public function updateRole(UpdateUserRoleRequest $request, User $user)
    {
        // Remove all existing roles and assign the new one (if provided)
        DB::transaction(function () use ($request, $user) {
            $user->syncRoles([]);

            if ($request->has('role_id')) {
                $user->assignRole($request->validated('role_id'));
            }
        });

        // Reload relationships
        $this->loadUserAccess($user);

        if ($request->wantsJson()) {
            return new UserProfileResource($user);
        }

        return back()->with('success', __('Role updated successfully'));
    }

    /**
     * Sync direct permissions for the specified user (extra permissions beyond role).
     */
    public function syncPermissions(SyncDirectPermissionsRequest $request, User $user)
    {
        $denied = array_values(array_map('intval', $request->validated('denied_permissions', [])));
        $direct = array_values(array_diff(
            array_map('intval', $request->validated('permissions', [])),
            $denied,
        ));

        DB::transaction(function () use ($user, $direct, $denied) {
            $user->syncPermissions($direct);

            $user->forceFill(['denied_permissions' => $denied])->save();
        });

        // Reload relationships
        $this->loadUserAccess($user);

        if ($request->wantsJson()) {
            return new UserProfileResource($user);
        }

        return back()->with('success', __('Permissions synced successfully'));
    }

    /**
     * Remove the specified user (deactivate).
     */
    public function destroy(Request $request, User $user)
    {
        Gate::authorize('delete', $user);

        // Deactivate instead of deleting
        if (! $user->deactivateUnlessLastAdmin()) {
            return $this->lastAdminResponse($request);
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => __('User deactivated successfully')]);
        }

        return redirect()->back()->with('success', __('User deactivated successfully'));
    }

    /**
     * Re-send the invitation, or hand the admin a fresh link to deliver
     * themselves when mail is down.
     */
    public function resendInvitation(Request $request, User $user)
    {
        Gate::authorize('update', $user);
        $request->validate(['send' => ['nullable', 'boolean']]);

        $url = $this->issueInvitation($user, $request->boolean('send', true));

        if ($request->wantsJson()) {
            return response()->json(['url' => $url]);
        }

        return redirect()->back()->with('invitation_url', $url);
    }

    /**
     * Get activities for the specified user.
     */
    public function activities(Request $request, User $user, UserActivityService $activityService)
    {
        Gate::authorize('view', $user);
        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        $activities = $activityService->getUserActivities($user, $perPage);

        return response()->json([
            'data' => $activities->items(),
            'current_page' => $activities->currentPage(),
            'last_page' => $activities->lastPage(),
            'per_page' => $activities->perPage(),
            'total' => $activities->total(),
        ]);
    }

    private function loadUserAccess(User $user): void
    {
        $user->load([
            'roles' => fn ($query) => $query->withCount('users'),
            'roles.permissions',
            'permissions',
        ]);
    }

    private function issueInvitation(User $user, bool $send): string
    {
        $token = Password::broker('invitations')->createToken($user);
        $url = UserInvitation::url($token, $user->email);

        if ($send) {
            $user->notify(new UserInvitation($token));
        }

        return $url;
    }

    private function lastAdminResponse(Request $request)
    {
        $message = __('The last active admin cannot be deactivated or deleted.');

        if ($request->wantsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return redirect()->back()->withErrors(['error' => $message]);
    }
}
