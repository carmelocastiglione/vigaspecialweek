<?php

use App\Enums\ActivityType;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\Category;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $beneficiaries = TrackGroup::TUTTI->value;

    public string $categoryId = '';

    public string $teacherId = '';

    public bool $showLikedOnly = false;

    public function boot(SettingsService $settings): void
    {
        abort_unless($settings->isPublished(SettingsService::LIKES_PUBLISHED), 403);
    }

    public function mount(): void
    {
        if (request()->routeIs('public.activities') && Auth::user()?->hasRole('student')) {
            $this->redirectRoute('student.activities');
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedBeneficiaries(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryId(): void
    {
        $this->resetPage();
    }

    public function updatedTeacherId(): void
    {
        $this->resetPage();
    }

    public function updatedShowLikedOnly(): void
    {
        $this->resetPage();
    }

    public function unlike(Activity $activity): void
    {
        Gate::authorize('likeActivityAsStudent', $activity);

        $this->currentUser()->likedActivities()->detach($activity->id);
    }

    public function with(): array
    {
        $user = Auth::user();
        $isStudent = $user instanceof User && $user->hasRole('student');

        if ($isStudent) {
            Gate::authorize('browseStudentActivities', Activity::class);
        }

        abort_if($this->showLikedOnly && ! $isStudent, 403);

        $studentGroup = $isStudent ? $user->studentProfile?->trackGroup() : null;

        $activities = Activity::query()
            ->where('activity_type', ActivityType::ENRICHMENT->value)
            ->when($this->search !== '', fn (Builder $query) => $query->whereLike('title', "%{$this->search}%"))
            ->when($studentGroup, fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->whereNull('track_group')->orWhereIn('track_group', [TrackGroup::TUTTI->value, $studentGroup->value])
            ))
            ->when($this->beneficiaries !== TrackGroup::TUTTI->value && ($studentGroup === null || $this->beneficiaries === $studentGroup->value), fn (Builder $query) => $query->where('track_group', $this->beneficiaries))
            ->when($this->categoryId !== '', fn (Builder $query) => $query->whereHas('enrichmentActivity', fn (Builder $query) => $query->where('category_id', $this->categoryId)))
            ->when($this->teacherId !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->where('user_id', $this->teacherId)->orWhere('secondary_user_id', $this->teacherId)
            ))
            ->with(['enrichmentActivity.category', 'user', 'secondaryUser']);

        if ($isStudent) {
            $activities->when(
                $this->showLikedOnly,
                fn (Builder $query) => $query->whereHas('likedByUsers', fn (Builder $query) => $query->where('users.id', $user->id))
                    ->select('activities.*')->selectRaw('1 as liked_by_current_user'),
                fn (Builder $query) => $query->withExists([
                    'likedByUsers as liked_by_current_user' => fn (Builder $query) => $query->where('users.id', $user->id),
                ])
            );
        }

        return [
            'activities' => $activities->orderBy('title')->orderBy('id')->paginate(15),
            'isStudent' => $isStudent,
            'beneficiaryGroups' => $studentGroup ? [TrackGroup::TUTTI, $studentGroup] : TrackGroup::cases(),
            'categories' => Category::query()->orderBy('description')->get(),
            'teachers' => User::query()
                ->whereIn('id', Activity::query()->select('user_id')->where('activity_type', ActivityType::ENRICHMENT->value))
                ->orWhereIn('id', Activity::query()->select('secondary_user_id')->where('activity_type', ActivityType::ENRICHMENT->value))
                ->orderBy('surname')
                ->orderBy('name')
                ->get(),
        ];
    }

    public function render(): View
    {
        return $this->view()->layout(Auth::check() ? 'layouts::app' : 'layouts::home');
    }

    private function currentUser(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<div @class(['flex flex-col gap-8', 'mx-auto max-w-7xl px-6 py-10' => auth()->guest()])>
    @guest
        <flux:link :href="route('home')">Torna alla pagina iniziale</flux:link>
    @endguest
    <x-page-header
        variant="soft"
        :eyebrow="$isStudent ? 'Viga Special Week / studenti' : 'Viga Special Week'"
        title="Attività"
        :description="$isStudent ? 'Scopri le proposte, trova quelle che fanno per te e lascia un like per segnalarle.' : 'Scopri le attività di potenziamento proposte durante la Viga Special Week.'"
    />

    @if ($isStudent)
        <flux:callout icon="information-circle" color="blue">
            <flux:callout.text>
                Da questa pagina puoi consultare le attività di potenziamento proposte durante la Viga Special Week e scegliere le tue preferite.
                <strong>La scelta non implica che ti saranno assegnate queste attività: serve solo a fini statistici.</strong>
            </flux:callout.text>
        </flux:callout>
    @endif

    <flux:card>
        <flux:field>
            <flux:label>Ricerca</flux:label>
            <flux:input
                wire:model.live.debounce.300ms="search"
                type="text"
                placeholder="Cerca per titolo..."
                icon="magnifying-glass"
            />
        </flux:field>
        <div class="mt-6 grid gap-4 md:grid-cols-3">
            <flux:field>
                <flux:label>Beneficiari</flux:label>
                <flux:select wire:model.live="beneficiaries">
                    @foreach ($beneficiaryGroups as $group)
                        <option value="{{ $group->value }}" wire:key="beneficiary-{{ $group->value }}">{{ $group->label() }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field>
                <flux:label>Categoria</flux:label>
                <flux:select wire:model.live="categoryId">
                    <option value="">Tutte le categorie</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" wire:key="category-{{ $category->id }}">{{ $category->description }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field>
                <flux:label>Docente</flux:label>
                <flux:select wire:model.live="teacherId">
                    <option value="">Tutti i docenti</option>
                    @foreach ($teachers as $teacher)
                        <option value="{{ $teacher->id }}" wire:key="teacher-{{ $teacher->id }}">{{ $teacher->surname }} {{ $teacher->name }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>
        @if ($isStudent)
            <div class="mt-6">
                <flux:checkbox wire:model.live="showLikedOnly" label="Mostra solo le attività che mi piacciono" />
            </div>
        @endif
    </flux:card>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($activities as $activity)
            <flux:card wire:key="activity-{{ $activity->id }}" class="flex h-full flex-col gap-5 rounded-2xl border-violet-200 bg-gradient-to-br from-white to-violet-50 shadow-sm transition hover:border-violet-300 hover:shadow-lg dark:border-violet-800 dark:from-zinc-900 dark:to-violet-950">
                <div class="flex flex-1 flex-col items-start gap-3">
                    @if ($activity->enrichmentActivity?->category)
                        <flux:badge size="sm" color="violet">{{ $activity->enrichmentActivity->category->description }}</flux:badge>
                    @endif
                    <flux:heading size="lg" level="2">{{ $activity->title }}</flux:heading>
                    @if ($activity->description)
                        <flux:text>{{ \Illuminate\Support\Str::limit($activity->description, 150, ' [...]') }}</flux:text>
                    @endif
                </div>
                @php($activityTeachers = collect([$activity->user, $activity->secondaryUser])->filter())
                @if ($activity->enrichmentActivity?->external)
                    <div class="flex flex-wrap gap-2">
                        <flux:badge size="sm" icon="user" color="zinc">Esterno</flux:badge>
                    </div>
                @elseif ($activityTeachers->isNotEmpty())
                    <div class="flex flex-wrap gap-2">
                        @foreach ($activityTeachers as $teacher)
                            <flux:badge size="sm" icon="user" color="zinc" wire:key="activity-{{ $activity->id }}-teacher-{{ $teacher->id }}">{{ $teacher->name }} {{ $teacher->surname }}</flux:badge>
                        @endforeach
                    </div>
                @endif
                <div class="flex items-center justify-between gap-3 border-t border-violet-100 pt-4 dark:border-violet-800">
                    <flux:link :href="route($isStudent ? 'student.activities.show' : 'public.activities.show', $activity)" :aria-label="'Visualizza dettagli: ' . $activity->title" wire:navigate>
                        Visualizza dettagli
                    </flux:link>
                    @if ($isStudent && $showLikedOnly)
                        <flux:button
                            type="button"
                            variant="ghost"
                            class="rounded-full"
                            wire:click.preserve-scroll="unlike({{ $activity->id }})"
                            aria-label="Mi piace: {{ $activity->title }}"
                            aria-pressed="true"
                            title="Rimuovi like"
                        >
                            <flux:icon.heart
                                variant="solid"
                                class="text-red-600 dark:text-red-400"
                            />
                        </flux:button>
                    @elseif ($isStudent)
                        <livewire:activity-like-button
                            :activity="$activity"
                            :liked-by-current-user="$activity->liked_by_current_user"
                            :key="'activity-like-button-'.$activity->id"
                        />
                    @endif
                </div>
            </flux:card>
        @empty
            <flux:text>Nessuna attività disponibile.</flux:text>
        @endforelse
    </div>

    {{ $activities->links() }}
</div>