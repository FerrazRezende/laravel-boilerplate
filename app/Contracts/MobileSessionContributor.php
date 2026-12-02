<?php

declare(strict_types=1);

namespace App\Contracts;

use Modules\Identity\Models\User;

/**
 * One module's share of the mobile session snapshot (`GET /api/v1/me`).
 *
 * A module registers its contributor by tagging it with this interface in its
 * own service provider; the core never learns which modules exist.
 */
interface MobileSessionContributor
{
    /** The top-level key this contributor owns in the snapshot. */
    public function key(): string;

    public function payload(User $user): mixed;
}
