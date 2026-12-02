<?php

use App\Enums\ActivityType;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\Category;
use App\Models\User;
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

    public function like(Activity $activity): void
    {
        Gate::authorize('likeActivityAsStudent', $activity);

        $activity->likeBy($this->currentUser());
    }

    public function unlike(Activity $activity): void
    {
        Gate::authorize('likeActivityAsStudent', $activity);

        $this->currentUser()->likedActivities()->detach($activity->id);
    }

    public function with(): array
    {
        Gate::authorize('browseStudentActivities', Activity::class);

        $user = $this->currentUser();
        $studentGroup = $user->studentProfile?->trackGroup();

        return [
            'activities' => Activity::query()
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
                ->when($this->showLikedOnly, fn (Builder $query) => $query->whereHas(
                    'likedByUsers', fn (Builder $query) => $query->where('users.id', $user->id)
                ))
                ->with(['enrichmentActivity.category', 'user', 'secondaryUser'])
                ->withExists([
                    'likedByUsers as liked_by_current_user' => fn (Builder $query) => $query->where('users.id', $user->id),
                ])
                ->orderBy('title')
                ->orderBy('id')
                ->paginate(15),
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

    private function currentUser(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<div class="flex flex-col gap-8">
    <div class="flex flex-col gap-2">
        <flux:heading size="xl" level="1">Attività</flux:heading>
        <flux:subheading size="lg">Scopri le attività ed esprimi il tuo interesse.</flux:subheading>
    </div>

    <flux:callout icon="information-circle" color="blue">
        <flux:callout.text>
            Da questa pagina puoi consultare le attività di potenziamento proposte durante la Viga Special Week e scegliere le tue preferite.
            <strong>La scelta non implica che ti saranno assegnate queste attività: serve solo a fini statistici.</strong>
        </flux:callout.text>
    </flux:callout>

    <flux:card>
        <flux:field>
            <flux:label>Ricerca</flux:label>
            <flux:input
                wire:model.live="search"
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
        <div class="mt-6">
            <flux:checkbox wire:model.live="showLikedOnly" label="Mostra solo le attività che mi piacciono" />
        </div>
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
                    <flux:link :href="route('student.activities.show', $activity)" :aria-label="'Visualizza dettagli: ' . $activity->title" wire:navigate>
                        Visualizza dettagli
                    </flux:link>
                    <flux:button
                        type="button"
                        variant="ghost"
                        class="rounded-full"
                        wire:click.preserve-scroll="{{ $activity->liked_by_current_user ? 'unlike' : 'like' }}({{ $activity->id }})"
                        aria-label="Mi piace: {{ $activity->title }}"
                        aria-pressed="{{ $activity->liked_by_current_user ? 'true' : 'false' }}"
                        title="{{ $activity->liked_by_current_user ? 'Rimuovi like' : 'Metti like' }}"
                    >
                        <flux:icon.heart
                            :variant="$activity->liked_by_current_user ? 'solid' : 'outline'"
                            @class([
                                'text-red-600 dark:text-red-400' => $activity->liked_by_current_user,
                                'text-zinc-500 dark:text-zinc-400' => ! $activity->liked_by_current_user,
                            ])
                        />
                    </flux:button>
                </div>
            </flux:card>
        @empty
            <flux:text>Nessuna attività disponibile.</flux:text>
        @endforelse
    </div>

    {{ $activities->links() }}
</div>