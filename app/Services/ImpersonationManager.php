<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationManager
{
    public const SESSION_KEY = 'impersonation';

    public const SWITCHING_KEY = 'impersonation_switching';

    public function originalAdmin(Request $request): ?User
    {
        $originalId = $request->session()->get(self::SESSION_KEY.'.original_user_id');
        $targetId = $request->session()->get(self::SESSION_KEY.'.user_id');
        $currentUser = $request->user();

        if (! $currentUser instanceof User || ! is_int($originalId) || ! is_int($targetId)
            || $currentUser->getKey() !== $targetId || $originalId === $targetId) {
            return null;
        }

        $original = User::find($originalId);

        return $original?->isAdmin() ? $original : null;
    }

    public function start(Request $request, User $target): void
    {
        $original = $request->user();

        abort_unless($original instanceof User && $original->isAdmin(), 403);
        abort_if($request->session()->has(self::SESSION_KEY) || $original->is($target), 403);

        $this->clearSession($request);
        $request->session()->put(self::SESSION_KEY, [
            'original_user_id' => $original->getKey(),
            'user_id' => $target->getKey(),
        ]);
        $this->loginWithoutRecording($request, $target);
    }

    public function stop(Request $request): void
    {
        $original = $this->originalAdmin($request);
        abort_unless($original !== null, 403);

        $this->clearSession($request);
        $this->loginWithoutRecording($request, $original);
    }

    public function clearSession(Request $request): void
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function loginWithoutRecording(Request $request, User $user): void
    {
        $request->session()->put(self::SWITCHING_KEY, true);
        Auth::guard('web')->login($user);
        $request->session()->forget(self::SWITCHING_KEY);
    }
}
