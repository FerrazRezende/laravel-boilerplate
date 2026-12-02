<?php

declare(strict_types=1);

namespace Modules\Identity\Mobile;

use App\Contracts\MobileSessionContributor;
use Modules\Identity\Models\User;

class UserContributor implements MobileSessionContributor
{
    public function key(): string
    {
        return 'user';
    }

    public function payload(User $user): array
    {
        return $user->toArray();
    }
}
