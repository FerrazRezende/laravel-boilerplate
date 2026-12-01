<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Policies;

use Illuminate\Auth\Access\Response;
use Modules\FeatureFlags\Models\FeatureSetting;
use Modules\Identity\Models\User;

// Whether a flag is on for someone is decided by FeatureFlagService, and admins
// get no exemption there. This policy only guards the screen that edits flags.
class FeatureSettingPolicy
{
    public function viewAny(User $user): Response
    {
        return $this->allowIf($user->checkPermission('features.view'));
    }

    public function update(User $user, ?FeatureSetting $setting = null): Response
    {
        return $this->allowIf($user->checkPermission('features.edit'));
    }

    private function allowIf(bool $allowed): Response
    {
        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
