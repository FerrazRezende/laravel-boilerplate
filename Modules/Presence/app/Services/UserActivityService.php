<?php

declare(strict_types=1);

namespace Modules\Presence\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Redis;
use Modules\Identity\Models\User;
use Modules\Presence\Enums\UserActivityTypeEnum;
use Modules\Presence\Enums\UserStatusEnum;
use Modules\Presence\Models\UserActivity;

final readonly class UserActivityService
{
    public function __construct() {}

    public function logStatusChange(User $user, UserStatusEnum $from, UserStatusEnum $to, ?array $metadata = null): UserActivity
    {
        return UserActivity::create([
            'user_id' => $user->id,
            'activity_type' => UserActivityTypeEnum::STATUS_CHANGED,
            'from_status' => $from,
            'to_status' => $to,
            'metadata' => $metadata,
        ]);
    }

    public function getUserActivities(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return UserActivity::forUser($user->id)
            ->recent()
            ->paginate($perPage);
    }

    public function logPageView(User $user, string $path): void
    {
        $throttleKey = "user:{$user->id}:page_view_throttle";

        // SET NX is the lock: two concurrent requests cannot both pass the
        // check the way an EXISTS-then-SETEX pair allowed them to.
        $locked = Redis::set($throttleKey, '1', 'EX', 60, 'NX');

        if (! $locked) {
            return;
        }

        UserActivity::create([
            'user_id' => $user->id,
            'activity_type' => UserActivityTypeEnum::PAGE_VIEW,
            'from_status' => null,
            'to_status' => null,
            'metadata' => [
                'path' => $path,
            ],
        ]);
    }
}
