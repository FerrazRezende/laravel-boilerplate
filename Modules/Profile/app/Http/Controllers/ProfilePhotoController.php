<?php

declare(strict_types=1);

namespace Modules\Profile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Profile\Http\Requests\UpdateProfilePhotoRequest;
use Modules\Profile\Services\ProfilePictureService;

class ProfilePhotoController extends Controller
{
    public function __construct(
        private ProfilePictureService $profilePictureService
    ) {}

    public function store(UpdateProfilePhotoRequest $request): RedirectResponse
    {
        $this->withLockedUser(function (User $user) use ($request): void {
            $this->replacePhoto($user, $request);
        });

        return redirect()
            ->back()
            ->with('toast', [
                'message' => __('Profile photo updated successfully'),
                'type' => 'success',
            ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->withLockedUser(function (User $user): void {
            $avatarPath = $user->getRawOriginal('avatar');

            // Clear the reference before touching storage: if the delete
            // fails the file is left orphaned, which is recoverable, whereas
            // the reverse order can leave the user pointing at a gone file.
            $user->update(['avatar' => null]);

            if ($avatarPath) {
                $this->profilePictureService->delete($avatarPath);
            }
        });

        return redirect()
            ->back()
            ->with('toast', [
                'message' => __('Profile photo removed successfully'),
                'type' => 'success',
            ]);
    }

    /**
     * Two uploads racing both used to read the same old path and leave the
     * loser's file behind, with nobody pointing at it. Row lock serialises
     * them so each one sees the previous upload and cleans it up.
     */
    private function withLockedUser(callable $callback): void
    {
        DB::transaction(function () use ($callback): void {
            $user = User::whereKey(Auth::id())->lockForUpdate()->firstOrFail();

            $callback($user);
        });
    }

    private function replacePhoto(User $user, UpdateProfilePhotoRequest $request): void
    {
        $oldAvatarPath = $user->getRawOriginal('avatar');
        $photoPath = $this->profilePictureService->upload($user, $request->file('photo'));

        $user->update(['avatar' => $photoPath]);

        if ($oldAvatarPath && $oldAvatarPath !== $photoPath) {
            $this->profilePictureService->delete($oldAvatarPath);
        }
    }
}
