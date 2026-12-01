<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Listeners;

use Laravel\Pennant\Feature;
use Modules\FeatureFlags\Models\FeatureSetting;
use Modules\Identity\Models\User;

/**
 * A deleted account has no business holding resolved flag values or a seat on
 * a user allowlist. The history is deliberately left alone: it is the audit
 * trail the admin needs after the deletion.
 */
final class ForgetDeletedUserFeatures
{
    public function handle(User $user): void
    {
        Feature::for($user)->forget(array_keys(config('features.definitions', [])));
        $this->removeFromAllowlists($user);
    }

    private function removeFromAllowlists(User $user): void
    {
        FeatureSetting::query()
            ->whereJsonContains('user_ids', (string) $user->id)
            ->get()
            ->each(function (FeatureSetting $setting) use ($user): void {
                $remaining = array_values(array_diff($setting->user_ids ?? [], [(string) $user->id]));
                $setting->update(['user_ids' => $remaining ?: null]);
            });
    }
}
