<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\ImpersonationManager;
use Illuminate\Auth\Events\Login;

class RecordUserLogin
{
    /**
     * Handle the event.
     */
    public function handle(Login $event): void
    {
        if (! $event->user instanceof User || session()->get(ImpersonationManager::SWITCHING_KEY, false)) {
            return;
        }

        $event->user->forceFill([
            'last_login_at' => now(),
        ])->save();
    }
}
