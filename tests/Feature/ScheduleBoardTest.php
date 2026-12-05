<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\Classroom;
use App\Models\ScheduleSlot;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('provides an administrator-only page and sidebar entry', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $this->get(route('admin.schedule'))->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('admin.schedule'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.schedule'))->assertOk()
        ->assertSee('Orario')->assertSee(route('admin.schedule'))->assertSee('Seleziona un elemento');
});

it('shows slots and assignments by effective teacher, classroom and repetition', function () {
    $teacher = User::factory()->create(['name' => 'Laura', 'surname' => 'Verdi']);
    $teacher->assignRole('teacher');
    $secondaryTeacher = User::factory()->create(['name' => 'Paolo', 'surname' => 'Neri']);
    $secondaryTeacher->assignRole('teacher');
    $otherTeacher = User::factory()->create();
    $otherTeacher->assignRole('teacher');
    $room = Classroom::create(['internal_id' => 'A1', 'description' => 'Aula grande']);
    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'title' => 'Matematica',
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
    ]);
    $repetition = ActivityRepetition::factory()->create([
        'activity_id' => $activity->id,
        'name' => 'Gruppo A',
    ]);
    $otherRepetition = ActivityRepetition::factory()->create(['user_id' => $otherTeacher->id]);
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    $first = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $monday->id, 'classroom_id' => $room->id]);
    $second = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $otherRepetition->id, 'schedule_slot_id' => $monday->id, 'user_id' => $teacher->id, 'classroom_id' => $room->id]);
    $excluded = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $tuesday->id, 'user_id' => $otherTeacher->id]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('selectedId', $teacher->id)
        ->assertSee('Lunedì')->assertSee('Martedì')->assertSee('08:00–09:00')->assertSee('09:00–10:00')
        ->assertSee('Matematica')->assertSee('Gruppo A')->assertSee('Aula grande (A1)');
    expect($board->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $second->id]);
    $secondaryBoard = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('selectedId', $secondaryTeacher->id)
        ->assertSee('Neri Paolo');
    expect($secondaryBoard->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $excluded->id]);

    $board->set('view', 'classrooms')->set('selectedId', $room->id);
    expect($board->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $second->id]);
    $board->set('view', 'repetitions')->set('selectedId', $repetition->id);
    expect($board->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $excluded->id]);
});

it('opens an editor with the selected slot and resource and restricts editing to visible assignments', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $secondaryTeacher = User::factory()->create();
    $secondaryTeacher->assignRole('teacher');
    $room = Classroom::create(['description' => 'Aula A']);
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $repetition = ActivityRepetition::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
    ]);
    $slot = ScheduleSlot::factory()->create();
    $assignment = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id, 'classroom_id' => $room->id]);
    $other = ActivityRepetitionSlot::factory()->create();

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('view', 'classrooms')->set('selectedId', $room->id)
        ->call('openSlot', $slot->id)->assertSet('showEditor', true)->assertSet('editorSlotId', $slot->id)->set('editorRepetitionId', $repetition->id)
        ->assertSee('Nuova assegnazione')->assertSee('Assegna uno slot')
        ->call('openAssignment', $assignment->id)->assertSet('editorRepetitionId', $repetition->id)
        ->assertSet('editorAssignmentId', $assignment->id)->assertSee('Modifica assegnazione');
    expect(fn () => $board->call('openAssignment', $other->id))->toThrow(ModelNotFoundException::class);
    $board->dispatch('schedule-updated')->assertSet('editorSlotId', null)->assertSet('showEditor', false);

    Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
        'embedded' => true, 'initialSlotId' => $slot->id, 'initialClassroomId' => $room->id, 'initialTeacherId' => $teacher->id,
        'initialSecondaryTeacherId' => $secondaryTeacher->id,
    ])->assertSet('scheduleSlotId', $slot->id)->assertSet('classroomId', $room->id)->assertSet('teacherId', $teacher->id)
        ->assertSet('secondaryTeacherId', $secondaryTeacher->id);
    Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
        'embedded' => true, 'initialAssignmentId' => $assignment->id,
    ])->assertSet('editingId', $assignment->id)->assertSet('classroomId', $room->id);
});

it('saves and deletes from the embedded editor while notifying the board', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $room = Classroom::create(['description' => 'Aula A']);
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $slot = ScheduleSlot::factory()->create();
    $params = [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
        'embedded' => true, 'initialSlotId' => $slot->id, 'initialClassroomId' => $room->id, 'initialTeacherId' => $teacher->id,
    ];
    Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', $params)
        ->call('save')->assertHasNoErrors()->assertDispatched('schedule-updated');
    $assignment = $repetition->repetitionSlots()->firstOrFail();
    expect($assignment->schedule_slot_id)->toBe($slot->id)
        ->and($assignment->classroom_id)->toBe($room->id)
        ->and($assignment->user_id)->toBe($teacher->id);

    Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
        'embedded' => true, 'initialAssignmentId' => $assignment->id,
    ])->call('delete', $assignment->id)->assertDispatched('schedule-updated');
    $this->assertModelMissing($assignment);
});

it('reauthorizes later board actions', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $slot = ScheduleSlot::factory()->create();
    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('selectedId', $teacher->id);
    $this->admin->removeRole('admin');
    $board->call('openSlot', $slot->id)->assertForbidden();
});
