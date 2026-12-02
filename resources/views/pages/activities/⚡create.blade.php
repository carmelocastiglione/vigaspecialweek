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

    public function mount(ActivityType $activityType): void
    {
        $this->activityType = $activityType;
        $this->authorize('create', Activity::class);
    }

    protected function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'internal_id' => ['nullable', 'string', 'max:255', Rule::unique('activities', 'internal_id')],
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
        $this->authorize('create', Activity::class);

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

            $activity = Activity::create($data);

            if ($this->activityType === ActivityType::REMEDIAL) {
                $activity->remedialActivity()->updateOrCreate([], $details);
            } else {
                $activity->enrichmentActivity()->updateOrCreate([], $details);
            }
        });

        session()->flash('status', 'Attività salvata con successo!');
        $this->redirect(route($this->routePrefix().'.index'));
    }

    public function with(): array
    {
        $this->authorize('create', Activity::class);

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
        <flux:heading size="lg">Nuovo {{ $activityType->label() }}</flux:heading>
    </div>

    @include('pages.activities.form', ['submitLabel' => 'Crea'])
</div>
