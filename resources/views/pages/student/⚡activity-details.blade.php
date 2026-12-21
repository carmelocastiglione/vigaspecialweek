<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

new class extends Component
{
    public Activity $activity;

    public function boot(SettingsService $settings): void
    {
        abort_unless($settings->isPublished(SettingsService::LIKES_PUBLISHED), 403);
    }

    public function mount(Activity $activity): void
    {
        if (request()->routeIs('public.activities.show') && Auth::user()?->hasRole('student')) {
            $this->redirectRoute('student.activities.show', ['activity' => $activity]);

            return;
        }

        $this->authorizeViewing($activity);
        $this->activity = $activity;
    }

    public function like(): void
    {
        Gate::authorize('likeActivityAsStudent', $this->activity);

        $this->activity->likeBy($this->currentUser());
    }

    public function unlike(): void
    {
        Gate::authorize('likeActivityAsStudent', $this->activity);

        $this->currentUser()->likedActivities()->detach($this->activity->id);
    }

    public function with(): array
    {
        $this->authorizeViewing($this->activity);

        $this->activity->loadMissing(['user', 'secondaryUser', 'enrichmentActivity.category']);
        $user = Auth::user();
        $isStudent = $user instanceof User && $user->hasRole('student');

        return [
            'isStudent' => $isStudent,
            'likedByCurrentUser' => $isStudent && $this->activity->likedByUsers()->whereKey($user->id)->exists(),
        ];
    }

    public function render(): View
    {
        return $this->view()->layout(Auth::check() ? 'layouts::app' : 'layouts::home');
    }

    private function authorizeViewing(Activity $activity): void
    {
        abort_unless($activity->activity_type === ActivityType::ENRICHMENT, 403);

        if (Auth::user()?->hasRole('student')) {
            Gate::authorize('viewStudentActivity', $activity);
        }
    }

    private function currentUser(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<div @class(['flex flex-col gap-6', 'mx-auto max-w-7xl px-6 py-10' => auth()->guest()])>
    <div>
        <flux:link :href="route($isStudent ? 'student.activities' : 'public.activities')" wire:navigate>
            Torna alle attività
        </flux:link>
    </div>

    <x-page-header
        variant="soft"
        :eyebrow="$activity->enrichmentActivity?->category?->description ?? 'Viga Special Week / studenti'"
        :title="$activity->title"
        description="Informazioni pratiche e dettagli dell'attività."
    />

    <flux:card class="flex flex-col items-start gap-5 rounded-2xl border-violet-200 bg-gradient-to-br from-white to-violet-50 dark:border-violet-800 dark:from-zinc-900 dark:to-violet-950">
        <div class="flex flex-col gap-2">
            <flux:heading level="2">Descrizione</flux:heading>
            <flux:text class="whitespace-pre-line text-base">{{ $activity->description ?: 'Nessuna descrizione disponibile.' }}</flux:text>
        </div>

        <dl class="grid w-full gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="font-semibold">Docenti</dt>
                <dd>
                    @if ($activity->user)
                        {{ $activity->user->name }} {{ $activity->user->surname }}
                    @endif
                    @if ($activity->user && $activity->secondaryUser), @endif
                    @if ($activity->secondaryUser)
                        {{ $activity->secondaryUser->name }} {{ $activity->secondaryUser->surname }}
                    @endif
                    @if (! $activity->user && ! $activity->secondaryUser)
                        Non specificati
                    @endif
                </dd>
            </div>
            <div>
                <dt class="font-semibold">Tipo di aula</dt>
                <dd>{{ $activity->classroom_type->label() }}</dd>
            </div>
            <div>
                <dt class="font-semibold">Numero massimo di studenti</dt>
                <dd>{{ $activity->max_students }}</dd>
            </div>
            <div>
                <dt class="font-semibold">Durata</dt>
                <dd>{{ $activity->duration }} {{ $activity->duration === 1 ? 'ora' : 'ore' }}</dd>
            </div>
            <div>
                <dt class="font-semibold">Indirizzo</dt>
                <dd>{{ $activity->track?->label() ?? 'Non specificato' }}</dd>
            </div>
            <div>
                <dt class="font-semibold">Beneficiari</dt>
                <dd>{{ $activity->track_group?->label() ?? 'Non specificati' }}</dd>
            </div>
            <div>
                <dt class="font-semibold">Attività esterna</dt>
                <dd>{{ match ($activity->enrichmentActivity?->external) {
                    true => 'Sì',
                    false => 'No',
                    default => 'Non specificato',
                } }}</dd>
            </div>
        </dl>

        <div class="flex flex-col gap-2">
            <flux:heading level="2">Note</flux:heading>
            <flux:text class="whitespace-pre-line">{{ filled($activity->note) ? $activity->note : 'Nessuna nota disponibile.' }}</flux:text>
        </div>

        @if ($isStudent)
            <flux:button
                type="button"
                :variant="$likedByCurrentUser ? 'filled' : 'primary'"
                wire:click.preserve-scroll="{{ $likedByCurrentUser ? 'unlike' : 'like' }}"
                wire:loading.attr="disabled"
                wire:target="like,unlike"
            >
                {{ $likedByCurrentUser ? 'Rimuovi dai preferiti' : 'Aggiungi ai preferiti' }}
            </flux:button>
        @endif
    </flux:card>
</div>