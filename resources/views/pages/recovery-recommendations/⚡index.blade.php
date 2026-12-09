<?php

use App\Enums\ActivityType;
use App\Enums\TrackGroup;
use App\Models\TeachingAssignment;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component
{
    public string $search = '';

    public function with(): array
    {
        abort_unless(Auth::user()?->hasRole('admin'), 403);

        $search = mb_strtolower(trim($this->search));

        $assignments = TeachingAssignment::query()
            ->with(['teacherProfile.user', 'schoolClass', 'subject'])
            ->withCount('recommendedStudents')
            ->when($search !== '', fn (Builder $query) => $query->whereHas('teacherProfile.user', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                $query->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(surname) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(email) LIKE ?', ["%{$search}%"]);
            })))
            ->get()
            ->filter(fn (TeachingAssignment $assignment) => $assignment->teacherProfile?->user !== null)
            ->sortBy([
                fn ($a, $b) => strcasecmp($a->teacherProfile->user->surname, $b->teacherProfile->user->surname),
                fn ($a, $b) => strcasecmp($a->teacherProfile->user->name, $b->teacherProfile->user->name),
                fn ($a, $b) => strcasecmp((string) $a->subject?->description, (string) $b->subject?->description),
                fn ($a, $b) => strcasecmp((string) $a->schoolClass?->description, (string) $b->schoolClass?->description),
            ]);

        $assignedStudentCounts = collect();
        $availableRepetitionCounts = collect();

        if ($assignments->isNotEmpty()) {
            $assignedStudentCounts = DB::table('activity_repetition_student')
                ->join('student_profiles', 'student_profiles.user_id', '=', 'activity_repetition_student.user_id')
                ->join('activity_repetitions', 'activity_repetitions.id', '=', 'activity_repetition_student.activity_repetition_id')
                ->join('activities', 'activities.id', '=', 'activity_repetitions.activity_id')
                ->join('remedial_activities', 'remedial_activities.activity_id', '=', 'activities.id')
                ->join('recovery_recommendations', 'recovery_recommendations.student_profile_id', '=', 'student_profiles.id')
                ->join('teaching_assignments', 'teaching_assignments.id', '=', 'recovery_recommendations.teaching_assignment_id')
                ->where('activities.activity_type', ActivityType::REMEDIAL->value)
                ->whereColumn('remedial_activities.subject_id', 'teaching_assignments.subject_id')
                ->whereColumn('student_profiles.school_class_id', 'teaching_assignments.school_class_id')
                ->whereIn('recovery_recommendations.teaching_assignment_id', $assignments->pluck('id'))
                ->select('recovery_recommendations.teaching_assignment_id')
                ->selectRaw('COUNT(DISTINCT student_profiles.id) AS assigned_students_count')
                ->groupBy('recovery_recommendations.teaching_assignment_id')
                ->get()
                ->mapWithKeys(fn (object $count) => [$count->teaching_assignment_id => (int) $count->assigned_students_count]);

            $availableRepetitionCounts = DB::table('activity_repetitions')
                ->join('activities', 'activities.id', '=', 'activity_repetitions.activity_id')
                ->join('remedial_activities', 'remedial_activities.activity_id', '=', 'activities.id')
                ->join('teaching_assignments', 'teaching_assignments.subject_id', '=', 'remedial_activities.subject_id')
                ->join('school_classes', 'school_classes.id', '=', 'teaching_assignments.school_class_id')
                ->where('activities.activity_type', ActivityType::REMEDIAL->value)
                ->whereIn('teaching_assignments.id', $assignments->pluck('id'))
                ->where(function (QueryBuilder $query): void {
                    $query->whereNull('remedial_activities.year')
                        ->orWhereColumn('remedial_activities.year', 'school_classes.year');
                })
                ->where(function (QueryBuilder $query): void {
                    $query->whereNull('activities.track_group')
                        ->orWhere('activities.track_group', TrackGroup::TUTTI->value)
                        ->orWhere(function (QueryBuilder $query): void {
                            $query->where('school_classes.year', '<=', 2)
                                ->where('activities.track_group', TrackGroup::BIENNIO->value);
                        })
                        ->orWhere(function (QueryBuilder $query): void {
                            $query->where('school_classes.year', '>', 2)
                                ->where('activities.track_group', TrackGroup::TRIENNIO->value);
                        });
                })
                ->select('teaching_assignments.id')
                ->selectRaw('COUNT(activity_repetitions.id) AS available_repetitions_count')
                ->groupBy('teaching_assignments.id')
                ->get()
                ->mapWithKeys(fn (object $count) => [$count->id => (int) $count->available_repetitions_count]);
        }

        $assignments->each(function (TeachingAssignment $assignment) use ($assignedStudentCounts, $availableRepetitionCounts): void {
            $assignment->setAttribute('assigned_students_count', $assignedStudentCounts->get($assignment->id, 0));
            $assignment->setAttribute('available_repetitions_count', $availableRepetitionCounts->get($assignment->id, 0));
        });

        return [
            'recommendationsPublished' => app(SettingsService::class)->isPublished(SettingsService::RECOMMENDATIONS_PUBLISHED),
            'assignments' => $assignments,
            'totalCount' => $assignments->sum('recommended_students_count'),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Segnalazioni rinforzo</flux:heading>
        <flux:subheading size="lg">Totale segnalazioni: {{ $totalCount }}</flux:subheading>
    </div>

    @include('partials.publication-status', ['label' => 'Segnalazioni rinforzo', 'published' => $recommendationsPublished])

    <flux:card>
        <flux:input wire:model.live.debounce.300ms="search" label="Cerca docente" placeholder="Nome, cognome o email..." icon="magnifying-glass" />
    </flux:card>

    <flux:card>
        @if ($assignments->isNotEmpty())
            <flux:table class="w-full">
                <flux:table.columns>
                    <flux:table.column>Docente</flux:table.column>
                    <flux:table.column class="w-40">Materia</flux:table.column>
                    <flux:table.column>Classe</flux:table.column>
                    <flux:table.column>Segnalazioni</flux:table.column>
                    <flux:table.column>Corsi disp.</flux:table.column>
                    <flux:table.column>Assegnazioni</flux:table.column>
                    <flux:table.column>Azioni</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($assignments as $assignment)
                        <flux:table.row wire:key="assignment-{{ $assignment->id }}">
                            <flux:table.cell class="max-w-0 truncate" title="{{ $assignment->teacherProfile->user->surname }} {{ $assignment->teacherProfile->user->name }}">{{ $assignment->teacherProfile->user->surname }} {{ $assignment->teacherProfile->user->name }}</flux:table.cell>
                            <flux:table.cell class="max-w-40 truncate" title="{{ $assignment->subject?->description }}">{{ $assignment->subject?->description }}</flux:table.cell>
                            <flux:table.cell class="max-w-0 truncate" title="{{ $assignment->schoolClass?->description }}">{{ $assignment->schoolClass?->description }}</flux:table.cell>
                            <flux:table.cell>{{ $assignment->recommended_students_count }}</flux:table.cell>
                            <flux:table.cell>{{ $assignment->available_repetitions_count }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge :color="$assignment->assigned_students_count === $assignment->recommended_students_count ? 'green' : 'red'">
                                    {{ $assignment->assigned_students_count }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:button size="sm" :href="route('admin.recovery-recommendations.show', $assignment)" wire:navigate>
                                    Gestisci studenti
                                </flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @else
            <flux:text>Nessun docente disponibile.</flux:text>
        @endif
    </flux:card>

</div>
