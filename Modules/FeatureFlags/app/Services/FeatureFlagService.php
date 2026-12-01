<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Modules\FeatureFlags\Enums\FeatureHistoryActionEnum;
use Modules\FeatureFlags\Enums\RolloutStrategyEnum;
use Modules\FeatureFlags\Models\FeatureHistory;
use Modules\FeatureFlags\Models\FeatureSetting;
use Modules\Identity\Models\User;

class FeatureFlagService
{
    /**
     * Get all available features with their current status.
     *
     * @return Collection<int, array>
     */
    public function getAllFeatures(): Collection
    {
        $definitions = config('features.definitions', []);
        $settings = FeatureSetting::all()->keyBy('feature_name');

        return collect($definitions)
            ->map(function (array $definition, string $name) use ($settings) {
                $setting = $settings->get($name);

                // With a setting, its status wins; otherwise fall back to the
                // environment default
                $isActive = $setting
                    ? $setting->is_active
                    : $this->isFeatureActiveByDefault($name);

                // Active by default with no setting: treat as "all"
                $strategy = $setting?->strategy ??
                    ($isActive ? RolloutStrategyEnum::ALL : RolloutStrategyEnum::INACTIVE);

                return $this->buildFeatureArray(
                    name: $name,
                    definition: $definition,
                    strategy: $strategy,
                    isActive: $isActive,
                    percentage: $setting?->percentage ?? 0,
                    userIds: $setting?->user_ids
                );
            })
            ->values();
    }

    /**
     * Get a single feature's configuration.
     */
    public function getFeature(string $featureName): ?array
    {
        $definition = $this->definitionOrNull($featureName);

        if (! $definition) {
            return null;
        }

        $setting = FeatureSetting::where('feature_name', $featureName)->first();

        // Same logic as getAllFeatures(), kept consistent
        $isActive = $setting
            ? $setting->is_active
            : $this->isFeatureActiveByDefault($featureName);

        $strategy = $setting?->strategy ??
            ($isActive ? RolloutStrategyEnum::ALL : RolloutStrategyEnum::INACTIVE);

        return $this->buildFeatureArray(
            name: $featureName,
            definition: $definition,
            strategy: $strategy,
            isActive: $isActive,
            percentage: $setting?->percentage ?? 0,
            userIds: $setting?->user_ids
        );
    }

    /**
     * Activate a feature with the given strategy.
     */
    public function activate(string $featureName, array $options, User $actor): array
    {
        $this->requireDefinition($featureName);

        $strategy = RolloutStrategyEnum::from($options['strategy'] ?? RolloutStrategyEnum::ALL->value);
        abort_if(! $strategy->isActive(), 422);

        DB::transaction(function () use ($featureName, $strategy, $options, $actor): void {
            $setting = FeatureSetting::where('feature_name', $featureName)->first();
            $previousState = $setting?->toArray() ?? $this->defaultState($featureName);

            // Two requests can both see no row and try to insert. createOrFirst
            // catches the unique violation and returns the winner.
            $setting ??= FeatureSetting::query()->createOrFirst(
                ['feature_name' => $featureName],
                [
                    'strategy' => RolloutStrategyEnum::INACTIVE,
                    'percentage' => 0,
                    'user_ids' => null,
                    'is_active' => false,
                ],
            );

            if ($strategy === RolloutStrategyEnum::USERS) {
                $options['user_ids'] = $this->lockUsers($options['user_ids'] ?? []);
            }

            $setting->update([
                ...$this->strategyAttributes($strategy, $options),
                'is_active' => true,
            ]);

            $this->recordHistory($setting, FeatureHistoryActionEnum::ACTIVATED, $actor, $previousState, $setting->refresh()->toArray());

            // Purge Pennant cache so feature gets re-resolved
            Feature::purge($featureName);
        });

        return $this->getFeature($featureName);
    }

    /**
     * Deactivate a feature.
     */
    public function deactivate(string $featureName, User $actor): array
    {
        $this->requireDefinition($featureName);

        DB::transaction(function () use ($featureName, $actor): void {
            $setting = FeatureSetting::where('feature_name', $featureName)->first();
            $previousState = $setting?->toArray() ?? $this->defaultState($featureName);

            $setting ??= FeatureSetting::query()->createOrFirst(
                ['feature_name' => $featureName],
                [
                    'strategy' => RolloutStrategyEnum::INACTIVE,
                    'percentage' => 0,
                    'user_ids' => null,
                    'is_active' => false,
                ],
            );

            // Keep the rollout configuration so switching the flag back on
            // resumes the same audience instead of silently becoming "all".
            $setting->update(['is_active' => false]);

            $this->recordHistory($setting, FeatureHistoryActionEnum::DEACTIVATED, $actor, $previousState, $setting->refresh()->toArray());

            // Purge Pennant cache so feature gets re-resolved
            Feature::purge($featureName);
        });

        return $this->getFeature($featureName);
    }

    /**
     * Update feature rollout settings.
     */
    public function update(string $featureName, array $options, User $actor): array
    {
        $this->requireDefinition($featureName);

        DB::transaction(function () use ($featureName, $options, $actor): void {
            $setting = FeatureSetting::where('feature_name', $featureName)->firstOrFail();
            $previousState = $setting->toArray();

            $userIds = $options['user_ids'] ?? null;
            if ($userIds !== null) {
                $userIds = $this->lockUsers($userIds);
            }

            $updateData = array_filter([
                'percentage' => $options['percentage'] ?? null,
                'user_ids' => $userIds,
            ], fn ($v) => $v !== null);

            if (empty($updateData)) {
                return;
            }

            $setting->update($updateData);
            $this->recordHistory($setting, FeatureHistoryActionEnum::UPDATED, $actor, $previousState, $setting->refresh()->toArray());

            // Purge Pennant cache so feature gets re-resolved
            Feature::purge($featureName);
        });

        return $this->getFeature($featureName);
    }

    /**
     * Add a user to the feature's allowlist.
     */
    public function addUser(string $featureName, string $userId, User $actor): array
    {
        $this->requireDefinition($featureName);

        DB::transaction(function () use ($featureName, $userId, $actor): void {
            $setting = FeatureSetting::where('feature_name', $featureName)->firstOrFail();
            $previousState = $setting->toArray();

            $this->lockUsers([$userId]);

            $userIds = $setting->user_ids ?? [];
            if (in_array($userId, $userIds)) {
                return;
            }

            $userIds[] = $userId;
            $setting->update(['user_ids' => $userIds]);
            $this->recordHistory($setting, FeatureHistoryActionEnum::UPDATED, $actor, $previousState, $setting->refresh()->toArray());

            // Purge Pennant cache so feature gets re-resolved
            Feature::purge($featureName);
        });

        return $this->getFeature($featureName);
    }

    /**
     * Remove a user from the feature's allowlist.
     */
    public function removeUser(string $featureName, string $userId, User $actor): array
    {
        $this->requireDefinition($featureName);

        DB::transaction(function () use ($featureName, $userId, $actor): void {
            $setting = FeatureSetting::where('feature_name', $featureName)->firstOrFail();
            $previousState = $setting->toArray();

            $userIds = $setting->user_ids ?? [];
            $userIds = array_values(array_diff($userIds, [$userId]));

            $setting->update(['user_ids' => $userIds ?: null]);
            $this->recordHistory($setting, FeatureHistoryActionEnum::UPDATED, $actor, $previousState, $setting->refresh()->toArray());

            // Purge Pennant cache so feature gets re-resolved
            Feature::purge($featureName);
        });

        return $this->getFeature($featureName);
    }

    /**
     * Whether a feature is on for a user, as the `feature:` middleware sees it.
     * Goes through Pennant so the answer — and its cache — is the same one
     * every other caller gets.
     */
    public function isActiveForUser(string $featureName, User $user): bool
    {
        return Feature::for($user)->active($featureName);
    }

    /**
     * Names of the features active for a user, in one Pennant lookup.
     *
     * @return list<string>
     */
    public function getActiveFeaturesForUser(User $user): array
    {
        $names = array_keys(config('features.definitions', []));

        if ($names === []) {
            return [];
        }

        return array_keys(array_filter(Feature::for($user)->values($names)));
    }

    /**
     * The single place a flag's value is decided. Pennant calls this to fill
     * its cache; nothing else should re-derive the rules.
     */
    public function resolve(string $featureName, User $user): bool
    {
        return $this->decide($featureName, FeatureSetting::where('feature_name', $featureName)->first(), $user);
    }

    /**
     * Whether a visitor with no account sees the flag: only when it is on for
     * everyone. A percentage or user list cannot name a guest.
     */
    public function resolveForGuest(string $featureName): bool
    {
        $setting = FeatureSetting::where('feature_name', $featureName)->first();

        if (! $setting) {
            return $this->isFeatureActiveByDefault($featureName);
        }

        return $setting->is_active && $setting->strategy === RolloutStrategyEnum::ALL;
    }

    /**
     * The users the rollout itself reaches, reading the setting once.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    public function usersWithAccess(string $featureName, Collection $users): Collection
    {
        $setting = FeatureSetting::where('feature_name', $featureName)->first();

        return $users
            ->filter(fn (User $user) => $this->decide($featureName, $setting, $user))
            ->values();
    }

    /**
     * How many users the rollout reaches, without materialising every user
     * object on the flags screen.
     */
    public function countUsersWithAccess(string $featureName): int
    {
        $setting = FeatureSetting::where('feature_name', $featureName)->first();

        if ($setting === null) {
            return $this->isFeatureActiveByDefault($featureName) ? User::count() : 0;
        }

        if (! $setting->is_active) {
            return 0;
        }

        return match ($setting->strategy) {
            RolloutStrategyEnum::ALL => User::count(),
            RolloutStrategyEnum::USERS => User::query()
                ->whereIn('id', $setting->user_ids ?? [])
                ->count(),
            RolloutStrategyEnum::PERCENTAGE => User::query()
                ->pluck('id')
                ->filter(fn ($id) => $this->checkPercentage($featureName, $id, $setting->percentage))
                ->count(),
            RolloutStrategyEnum::INACTIVE => 0,
        };
    }

    /**
     * Allowlist ids must name real accounts. Locking them inside the writing
     * transaction stops a delete from turning a just-saved id into a dangling
     * one that the flag can never reach.
     *
     * @param  array<int, string>  $userIds
     * @return list<string>
     */
    private function lockUsers(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('strval', $userIds)));

        if ($userIds === []) {
            return [];
        }

        $existing = User::query()
            ->whereIn('id', $userIds)
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        abort_if(count($existing) !== count($userIds), 422);

        return $userIds;
    }

    // No admin exemption: a flag that is off is off for everyone, so an admin sees
    // what the users see. Admin power is RBAC (Gate::before), not flags.
    private function decide(string $featureName, ?FeatureSetting $setting, User $user): bool
    {
        if (! $setting) {
            return $this->isFeatureActiveByDefault($featureName);
        }

        if (! $setting->is_active) {
            return false;
        }

        return match ($setting->strategy) {
            RolloutStrategyEnum::ALL => true,
            RolloutStrategyEnum::PERCENTAGE => $this->checkPercentage($featureName, $user->id, $setting->percentage),
            RolloutStrategyEnum::USERS => in_array((string) $user->id, $setting->user_ids ?? [], true),
            RolloutStrategyEnum::INACTIVE => false,
        };
    }

    /**
     * Get history for a feature.
     */
    public function getHistory(string $featureName): Collection
    {
        $setting = FeatureSetting::where('feature_name', $featureName)->first();

        if (! $setting) {
            return collect();
        }

        return $setting->histories()
            ->with('actor')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (FeatureHistory $history) => [
                'id' => $history->id,
                'action' => $history->action->value,
                'action_label' => $history->action->label(),
                'actor' => $history->actor?->name ?? $history->actor?->email ?? __('Removed user'),
                'actor_active' => $history->actor !== null && $history->actor->isActive(),
                'previous_state' => $history->previous_state,
                'new_state' => $history->new_state,
                'created_at' => $history->created_at->toISOString(),
            ]);
    }

    /**
     * Check if a feature is active by default based on environment.
     */
    public function isFeatureActiveByDefault(string $featureName): bool
    {
        $env = config('app.env');

        // Dev/local/testing: every implemented feature is active
        if (in_array($env, ['local', 'development', 'dev', 'testing'])) {
            return true;
        }

        // Production: active once implemented_at reaches FIRST_DEPLOY_DATE
        $feature = $this->definitionOrNull($featureName);
        $deployDate = config('features.first_deploy_date');

        if (! ($feature['implemented_at'] ?? null) || ! $deployDate) {
            return false;
        }

        return Carbon::parse($feature['implemented_at'])
            ->lte(Carbon::parse($deployDate));
    }

    /**
     * Build a feature array from definition and settings.
     */
    private function buildFeatureArray(
        string $name,
        array $definition,
        RolloutStrategyEnum $strategy,
        bool $isActive,
        int $percentage = 0,
        ?array $userIds = null
    ): array {
        return [
            'name' => $name,
            'display_name' => $definition['name'],
            'description' => $definition['description'],
            'is_active' => $isActive,
            'strategy' => $strategy->value,
            'strategy_label' => $strategy->label(),
            'percentage' => $percentage,
            'user_ids' => $userIds,
        ];
    }

    private function definitionOrNull(string $featureName): ?array
    {
        return config('features.definitions', [])[$featureName] ?? null;
    }

    private function requireDefinition(string $featureName): void
    {
        abort_unless($this->definitionOrNull($featureName) !== null, 404, 'Feature not found');
    }

    /**
     * The state a flag had before any setting row existed, derived from the
     * environment default. Recording it keeps history from claiming an
     * already-active default was inactive.
     */
    private function defaultState(string $featureName): array
    {
        $active = $this->isFeatureActiveByDefault($featureName);

        return [
            'feature_name' => $featureName,
            'strategy' => ($active ? RolloutStrategyEnum::ALL : RolloutStrategyEnum::INACTIVE)->value,
            'percentage' => 0,
            'user_ids' => null,
            'is_active' => $active,
        ];
    }

    /**
     * Each strategy owns its own fields. Switching strategy clears the ones
     * that no longer apply instead of leaving stale values behind.
     *
     * @return array{strategy: RolloutStrategyEnum, percentage: int, user_ids: ?array}
     */
    private function strategyAttributes(RolloutStrategyEnum $strategy, array $options): array
    {
        return match ($strategy) {
            RolloutStrategyEnum::PERCENTAGE => [
                'strategy' => $strategy,
                'percentage' => (int) ($options['percentage'] ?? 0),
                'user_ids' => null,
            ],
            RolloutStrategyEnum::USERS => [
                'strategy' => $strategy,
                'percentage' => 0,
                'user_ids' => array_values($options['user_ids'] ?? []),
            ],
            RolloutStrategyEnum::ALL => [
                'strategy' => $strategy,
                'percentage' => 0,
                'user_ids' => null,
            ],
            RolloutStrategyEnum::INACTIVE => abort(422),
        };
    }

    /**
     * Deterministic percentage check, salted by feature so two flags at 10%
     * do not keep selecting the same users.
     */
    private function checkPercentage(string $featureName, string|int $userId, int $percentage): bool
    {
        $hash = (int) sprintf('%u', crc32($featureName.'|'.$userId));

        return ($hash % 100) < $percentage;
    }

    /**
     * Record a change in feature history.
     */
    private function recordHistory(FeatureSetting $setting, FeatureHistoryActionEnum $action, User $actor, ?array $previous, ?array $new): void
    {
        FeatureHistory::create([
            'feature_setting_id' => $setting->id,
            'action' => $action,
            'actor_id' => $actor->id,
            'previous_state' => $previous,
            'new_state' => $new,
        ]);
    }
}
