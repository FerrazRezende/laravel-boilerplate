<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\FeatureFlags\Http\Requests\ActivateFeatureRequest;
use Modules\FeatureFlags\Http\Requests\UpdateFeatureRequest;
use Modules\FeatureFlags\Http\Resources\FeatureCollection;
use Modules\FeatureFlags\Http\Resources\FeatureResource;
use Modules\FeatureFlags\Models\FeatureSetting;
use Modules\FeatureFlags\Services\FeatureFlagService;
use Modules\Identity\Models\User;

class FeatureFlagController extends Controller
{
    public function __construct(
        private FeatureFlagService $featureService
    ) {}

    /**
     * Display a listing of all features.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', FeatureSetting::class);
        $features = $this->featureService->getAllFeatures();

        if ($request->wantsJson()) {
            return new FeatureCollection($features);
        }

        return Inertia::render('Features/Index', [
            'features' => (new FeatureCollection($features))->toArray($request),
            'can' => ['update' => $request->user()->can('update', FeatureSetting::class)],
        ]);
    }

    /**
     * Display a specific feature.
     */
    public function show(Request $request, string $feature)
    {
        Gate::authorize('viewAny', FeatureSetting::class);
        $featureDto = $this->featureService->getFeature($feature);

        abort_unless($featureDto, 404, 'Feature not found');

        if ($request->wantsJson()) {
            return new FeatureResource($featureDto);
        }

        $history = $this->featureService->getHistory($feature);
        $search = $request->input('search');

        $users = User::select(['id', 'name', 'email', 'avatar'])
            ->matching($search)
            ->orderBy('name')
            ->paginate(20);

        return Inertia::render('Features/Show', [
            'feature' => (new FeatureResource($featureDto))->toArray($request),
            'history' => $history,
            'users' => $users->toArray(),
            'usersTotal' => User::count(),
            'usersWithAccessCount' => $this->featureService->countUsersWithAccess($feature),
            'filters' => ['search' => $search],
            'can' => ['update' => $request->user()->can('update', FeatureSetting::class)],
        ]);
    }

    /**
     * Activate a feature.
     */
    public function activate(ActivateFeatureRequest $request, string $feature)
    {
        $featureDto = $this->featureService->activate(
            $feature,
            [
                'strategy' => $request->validated('strategy'),
                'percentage' => $request->validated('percentage', 0),
                'user_ids' => $request->validated('user_ids'),
            ],
            $request->user()
        );

        if ($request->wantsJson()) {
            return new FeatureResource($featureDto);
        }

        return redirect()->back();
    }

    /**
     * Deactivate a feature.
     */
    public function deactivate(Request $request, string $feature)
    {
        Gate::authorize('update', FeatureSetting::class);
        $featureDto = $this->featureService->deactivate($feature, $request->user());

        if ($request->wantsJson()) {
            return new FeatureResource($featureDto);
        }

        return redirect()->back();
    }

    /**
     * Update feature settings.
     */
    public function update(UpdateFeatureRequest $request, string $feature)
    {
        $featureDto = $this->featureService->update(
            $feature,
            $request->validated(),
            $request->user()
        );

        return new FeatureResource($featureDto);
    }

    /**
     * Get feature history.
     */
    public function history(Request $request, string $feature)
    {
        Gate::authorize('viewAny', FeatureSetting::class);
        $history = $this->featureService->getHistory($feature);

        return response()->json(['data' => $history]);
    }

    /**
     * Add a user to the feature's allowlist.
     */
    public function addUser(Request $request, string $feature)
    {
        Gate::authorize('update', FeatureSetting::class);
        $request->validate(['user_id' => 'required|string|exists:users,id']);

        $featureDto = $this->featureService->addUser(
            $feature,
            $request->input('user_id'),
            $request->user()
        );

        return new FeatureResource($featureDto);
    }

    /**
     * Remove a user from the feature's allowlist.
     */
    public function removeUser(Request $request, string $feature, string $userId)
    {
        Gate::authorize('update', FeatureSetting::class);
        $featureDto = $this->featureService->removeUser(
            $feature,
            $userId,
            $request->user()
        );

        return new FeatureResource($featureDto);
    }
}
