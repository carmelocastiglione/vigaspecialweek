<?php

use App\Enums\ActivityType;
use App\Enums\ClassroomType;
use App\Enums\Track;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\Category;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public ActivityType $activityType;

    public Activity $activity;
    public string $title = '';
    public ?string $description = null;
    public ?string $internal_id = null;
    public ?int $user_id = null;
    public ?int $secondary_user_id = null;
    public string $classroom_type = 'aula';
    public int $max_students = 20;
    public int $duration = 2;
    public ?int $repetitions = null;
    public ?string $track = null;
    public ?string $track_group = null;
    public ?string $note = null;
    public ?int $subject_id = null;
    public ?int $year = null;
    public ?int $category_id = null;
    public ?string $external = null;

    public function mount(ActivityType $activityType, Activity $activity): void
    {
        $this->activityType = $activityType;
        $this->activity = $activity;
        abort_unless($activity->activity_type === $activityType, 404);
        $this->authorize('update', $activity);
        $activity->load(['remedialActivity', 'enrichmentActivity']);

        $this->title = $activity->title;
        $this->description = $activity->description;
        $this->internal_id = $activity->internal_id;
        $this->user_id = $activity->user_id;
        $this->secondary_user_id = $activity->secondary_user_id;
        $this->classroom_type = $activity->classroom_type->value;
        $this->max_students = $activity->max_students;
        $this->duration = $activity->duration;
        $this->repetitions = $activity->repetitions;
        $this->track = $activity->track?->value;
        $this->track_group = $activity->track_group?->value;
        $this->note = $activity->note;
        $this->subject_id = $activity->remedialActivity?->subject_id;
        $this->year = $activity->remedialActivity?->year;
        $this->category_id = $activity->enrichmentActivity?->category_id;
        $external = $activity->enrichmentActivity?->external;
        $this->external = $external === null ? null : ($external ? '1' : '0');
    }

    protected function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'internal_id' => ['nullable', 'string', 'max:255', Rule::unique('activities', 'internal_id')->ignore($this->activity->id)],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn (Builder $query) => $query->whereIn('id', User::query()->teachers()->select('id')))],
            'secondary_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn (Builder $query) => $query->whereIn('id', User::query()->teachers()->select('id')))],
            'classroom_type' => ['required', Rule::enum(ClassroomType::class)],
            'max_students' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'duration' => ['required', 'integer', 'min:0', 'max:255'],
            'repetitions' => ['nullable', 'integer', 'min:0', 'max:255'],
            'track' => ['nullable', Rule::enum(Track::class)],
            'track_group' => ['nullable', Rule::enum(TrackGroup::class)],
            'note' => ['nullable', 'string'],
        ];

        return $rules + ($this->activityType === ActivityType::REMEDIAL
            ? [
                'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
                'year' => ['nullable', 'integer', 'min:0', 'max:255'],
            ]
            : [
                'category_id' => ['nullable', 'integer', 'exists:categories,id'],
                'external' => ['nullable', Rule::in(['0', '1'])],
            ]);
    }

    public function save(): void
    {
        $this->authorize('update', $this->activity);
        abort_unless($this->activity->fresh()?->activity_type === $this->activityType, 404);

        $validated = $this->validate();
        $details = Arr::only($validated, $this->activityType === ActivityType::REMEDIAL
            ? ['subject_id', 'year']
            : ['category_id', 'external']);
        if (array_key_exists('external', $details)) {
            $details['external'] = $details['external'] === null || $details['external'] === ''
                ? null
                : $details['external'] === '1';
        }

        DB::transaction(function () use ($validated, $details): void {
            $data = Arr::except($validated, ['subject_id', 'year', 'category_id', 'external']);
            foreach (['description', 'internal_id', 'track', 'track_group', 'note'] as $field) {
                $data[$field] = filled($data[$field]) ? $data[$field] : null;
            }
            $data['activity_type'] = $this->activityType;

            $this->activity->update($data);

            if ($this->activityType === ActivityType::REMEDIAL) {
                $this->activity->remedialActivity()->updateOrCreate([], $details);
            } else {
                $this->activity->enrichmentActivity()->updateOrCreate([], $details);
            }
        });

        session()->flash('status', 'Attività salvata con successo!');
        $this->redirect(route($this->routePrefix().'.index'));
    }

    public function with(): array
    {
        $this->authorize('update', $this->activity);
        abort_unless($this->activity->fresh()?->activity_type === $this->activityType, 404);

        return [
            'routePrefix' => $this->routePrefix(),
            'subjects' => $this->activityType === ActivityType::REMEDIAL ? Subject::orderBy('description')->get() : collect(),
            'categories' => $this->activityType === ActivityType::ENRICHMENT ? Category::orderBy('description')->get() : collect(),
        ];
    }

    private function routePrefix(): string
    {
        return $this->activityType === ActivityType::REMEDIAL ? 'remedial-activities' : 'enrichment-activities';
    }
};
?>

<div>
    <div class="mb-6">
        <flux:heading size="lg">Modifica {{ $activityType->label() }}</flux:heading>
        <p class="text-gray-600 mt-2">{{ $activity->title }}</p>
    </div>

    @include('pages.activities.form', ['submitLabel' => 'Salva Modifiche'])
</div>
