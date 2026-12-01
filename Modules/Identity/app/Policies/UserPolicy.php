<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Identity\Models\User;

// Laravel finds this next to the model (Models -> Policies), in both layouts.
// Admins never reach these methods: Gate::before lets them through (RBAC only,
// feature flags are decided elsewhere). Everyone else needs the permission, and
// without it the record "does not exist", so the answer is 404, never 403.
class UserPolicy
{
    public function viewAny(User $user): Response
    {
        return $this->allowIf($user->checkPermission('users.view'));
    }

    public function view(User $user, User $target): Response
    {
        return $this->viewAny($user);
    }

    public function create(User $user): Response
    {
        return $this->allowIf($user->checkPermission('users.create'));
    }

    public function update(User $user, User $target): Response
    {
        return $this->allowIf($user->checkPermission('users.edit'));
    }

    public function delete(User $user, User $target): Response
    {
        return $this->allowIf($user->checkPermission('users.delete'));
    }

    // Granting roles or permissions would let a delegated editor promote
    // themselves, so only admins (via Gate::before) may do it.
    public function assignAccess(User $user): Response
    {
        return Response::denyAsNotFound();
    }

    public function impersonate(User $user, User $target): Response
    {
        return Response::denyAsNotFound();
    }

    private function allowIf(bool $allowed): Response
    {
        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
