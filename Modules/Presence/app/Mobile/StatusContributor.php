<?php

declare(strict_types=1);

namespace Modules\Presence\Mobile;

use App\Contracts\MobileSessionContributor;
use Modules\Identity\Models\User;
use Modules\Presence\Enums\UserStatusEnum;
use Modules\Presence\Services\UserStatusService;

class StatusContributor implements MobileSessionContributor
{
    public function __construct(private readonly UserStatusService $statuses) {}

    public function key(): string
    {
        return 'status';
    }

    public function payload(User $user): string
    {
        return $this->statuses->getStatusWithMetadata($user->id)['status'] ?? UserStatusEnum::defaultStatus()->value;
    }
}
