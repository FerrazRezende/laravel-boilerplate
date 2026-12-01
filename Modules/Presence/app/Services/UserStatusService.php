<?php

declare(strict_types=1);

namespace Modules\Presence\Services;

use Illuminate\Support\Facades\Redis;
use Modules\Identity\Models\User;
use Modules\Presence\Enums\UserStatusEnum;

/**
 * Persists the status a user explicitly chose (online/away/busy/offline via
 * the status picker). This is not the same question as "is this user's
 * browser currently connected" — that is answered live by a Reverb presence
 * channel (see routes/channels.php and useOnlinePresence.ts), which needs no
 * server-side storage at all. A user with no connection is
 * shown as offline by whoever's watching regardless of what this service
 * says, so this class only ever needs to track the chosen status while it's
 * fresh.
 */
final readonly class UserStatusService
{
    public function setOnline(User $user): void
    {
        $this->setStatus($user, UserStatusEnum::ONLINE);
    }

    /**
     * @return array{from: UserStatusEnum, to: UserStatusEnum}
     */
    public function setStatus(User $user, UserStatusEnum $status): array
    {
        $previousStatus = $this->getStatus($user);

        // No TTL: the chosen status must survive until the user changes it,
        // not silently fall back to online after five minutes. Whether they
        // are actually connected is answered live by the presence channel.
        Redis::set("user:{$user->id}:status", json_encode([
            'status' => $status->value,
            'updated_at' => now()->toIso8601String(),
        ]));

        return [
            'from' => $previousStatus,
            'to' => $status,
        ];
    }

    public function getStatus(User $user): UserStatusEnum
    {
        $data = Redis::get("user:{$user->id}:status");

        if ($data === false || $data === null) {
            return UserStatusEnum::defaultStatus();
        }

        return UserStatusEnum::from(json_decode($data, true)['status']);
    }

    /**
     * One MGET for the whole list instead of one GET per row.
     *
     * @param  array<int>  $userIds
     * @return array<int, string>
     */
    public function getMultipleStatuses(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $keys = array_map(fn ($userId) => "user:{$userId}:status", $userIds);
        $values = Redis::mget($keys);
        $statuses = [];

        foreach ($userIds as $index => $userId) {
            $data = $values[$index] ?? null;
            $statuses[$userId] = $data !== null
                ? json_decode($data, true)['status']
                : UserStatusEnum::defaultStatus()->value;
        }

        return $statuses;
    }

    /**
     * @return ?array{status: string, updated_at: string}
     */
    public function getStatusWithMetadata(string $userId): ?array
    {
        $data = Redis::get("user:{$userId}:status");

        if ($data === false || $data === null) {
            return null;
        }

        $decoded = json_decode($data, true);

        if (! isset($decoded['status'], $decoded['updated_at'])) {
            return null;
        }

        return [
            'status' => $decoded['status'],
            'updated_at' => $decoded['updated_at'],
        ];
    }
}
