<?php

use App\Enums\ActivityType;
use App\Models\ActivityRepetitionSlot;
use App\Models\ScheduleSlot;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

new class extends Component
{
    public function boot(SettingsService $settings): void
    {
        abort_unless(auth()->user()?->hasRole('teacher'), 403);
        abort_unless($settings->isPublished(SettingsService::TEACHER_SCHEDULE_PUBLISHED), 403);
    }

    public function with(): array
    {
        $scheduleSlots = ScheduleSlot::query()->orderBy('slot_number')->orderBy('day_of_week')->get();

        return [
            'slotsByNumber' => $scheduleSlots->groupBy('slot_number'),
            'days' => $scheduleSlots->contains('day_of_week', 6) ? ScheduleSlot::DAYS : array_diff_key(ScheduleSlot::DAYS, [6 => true]),
            'assignmentsBySlot' => ActivityRepetitionSlot::query()
                ->forTeacher(auth()->id())
                ->whereHas('activityRepetition.activity', fn (Builder $query) => $query->whereIn('activity_type', [ActivityType::REMEDIAL->value, ActivityType::ENRICHMENT->value]))
                ->with(['activityRepetition.activity.user', 'activityRepetition.activity.secondaryUser', 'activityRepetition.user', 'activityRepetition.secondaryUser', 'user', 'secondaryUser', 'classroom'])
                ->orderBy('id')->get()->groupBy('schedule_slot_id'),
        ];
    }
};
?>

<div class="flex flex-col gap-8">
    <x-page-header
        variant="soft"
        eyebrow="Area docente / orario"
        title="Il mio orario"
        description="Le attività alle quali sei stato assegnato come docente."
    />

    @include('partials.personal-schedule', ['isStudentSchedule' => false])
</div>