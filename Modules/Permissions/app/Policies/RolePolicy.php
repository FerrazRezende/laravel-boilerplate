<?php

declare(strict_types=1);

namespace Modules\Permissions\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Identity\Models\User;
use Spatie\Permission\Models\Role;

// Reading roles can be delegated with `roles.view`. Writing them cannot: whoever
// edits a role can give it every permission, so creating, editing and deleting
// roles stay with admins (through Gate::before).
class RolePolicy
{
    public function viewAny(User $user): Response
    {
        return $user->checkPermission('roles.view') ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): Response
    {
        return Response::denyAsNotFound();
    }

    public function update(User $user, Role $role): Response
    {
        return Response::denyAsNotFound();
    }

    public function delete(User $user, Role $role): Response
    {
        return Response::denyAsNotFound();
    }
}
