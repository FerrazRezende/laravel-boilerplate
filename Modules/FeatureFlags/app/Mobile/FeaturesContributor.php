<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Mobile;

use App\Contracts\MobileSessionContributor;
use Modules\FeatureFlags\Services\FeatureFlagService;
use Modules\Identity\Models\User;

class FeaturesContributor implements MobileSessionContributor
{
    public function __construct(private readonly FeatureFlagService $features) {}

    public function key(): string
    {
        return 'features';
    }

    /**
     * @return list<string>
     */
    public function payload(User $user): array
    {
        return $this->features->getActiveFeaturesForUser($user);
    }
}
