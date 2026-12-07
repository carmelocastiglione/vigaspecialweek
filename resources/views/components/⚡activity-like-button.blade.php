<?php

use App\Models\Activity;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public Activity $activity;

    #[Locked]
    public bool $likedByCurrentUser;

    public function boot(SettingsService $settings): void
    {
        abort_unless($settings->isPublished(SettingsService::LIKES_PUBLISHED), 403);
    }

    public function mount(Activity $activity, bool $likedByCurrentUser): void
    {
        $this->activity = $activity;
        $this->likedByCurrentUser = $likedByCurrentUser;
    }

    public function like(): void
    {
        Gate::authorize('likeActivityAsStudent', $this->activity);

        $this->activity->likeBy($this->currentUser());
        $this->likedByCurrentUser = true;
    }

    public function unlike(): void
    {
        Gate::authorize('likeActivityAsStudent', $this->activity);

        $this->currentUser()->likedActivities()->detach($this->activity->id);
        $this->likedByCurrentUser = false;
    }

    private function currentUser(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<flux:button
    type="button"
    variant="ghost"
    class="rounded-full"
    wire:click.preserve-scroll="{{ $likedByCurrentUser ? 'unlike' : 'like' }}"
    wire:loading.attr="disabled"
    wire:target="like,unlike"
    aria-label="Mi piace: {{ $activity->title }}"
    aria-pressed="{{ $likedByCurrentUser ? 'true' : 'false' }}"
    title="{{ $likedByCurrentUser ? 'Rimuovi like' : 'Metti like' }}"
>
    <flux:icon.heart
        :variant="$likedByCurrentUser ? 'solid' : 'outline'"
        @class([
            'text-red-600 dark:text-red-400' => $likedByCurrentUser,
            'text-zinc-500 dark:text-zinc-400' => ! $likedByCurrentUser,
        ])
    />
</flux:button>
