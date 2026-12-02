<?php

declare(strict_types=1);

namespace Modules\Permissions\Mobile;

use App\Contracts\MobileSessionContributor;
use Modules\Identity\Models\User;

class PermissionsContributor implements MobileSessionContributor
{
    public function key(): string
    {
        return 'permissions';
    }

    /**
     * @return list<string>
     */
    public function payload(User $user): array
    {
        return $user->getActualPermissions()->pluck('name')->all();
    }
}
