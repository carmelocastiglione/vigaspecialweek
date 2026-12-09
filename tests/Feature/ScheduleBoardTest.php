<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\Classroom;
use App\Models\RemedialActivity;
use App\Models\ScheduleSlot;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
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
        ->assertSee('Orario')->assertSee(route('admin.schedule'))->assertSee('Riepilogo')->assertSee('Nessuno slot disponibile');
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

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('view', 'teachers')->set('selectedId', $teacher->id)
        ->assertSee('Lunedì')->assertSee('Martedì')->assertSee('08:00–09:00')->assertSee('09:00–10:00')
        ->assertSee('Matematica')->assertSee('Gruppo A')->assertSee('Aula grande (A1)');
    expect($board->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $second->id]);
    $secondaryBoard = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('view', 'teachers')->set('selectedId', $secondaryTeacher->id);
    expect($secondaryBoard->viewData('resource')->id)->toBe($secondaryTeacher->id);
    expect($secondaryBoard->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $excluded->id]);

    $board->set('view', 'classrooms')->set('selectedId', $room->id);
    expect($board->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $second->id]);
    $board->set('view', 'repetitions')->set('selectedId', $repetition->id);
    expect($board->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $excluded->id]);
});

it('searches repetitions by activity title and shows their type and number even when named', function () {
    $activity = Activity::factory()->create(['title' => 'Laboratorio musicale', 'activity_type' => ActivityType::ENRICHMENT]);
    $first = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'name' => 'Gruppo A', 'repetition' => 2]);
    $second = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'name' => null, 'repetition' => null]);
    $other = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Matematica', 'activity_type' => ActivityType::REMEDIAL])->id, 'name' => 'Musicale', 'repetition' => 3]);
    $slot = ScheduleSlot::factory()->create();
    $assignment = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $first->id, 'schedule_slot_id' => $slot->id]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')
        ->set('view', 'repetitions')
        ->set('repetitionSearch', 'MUSICALE')
        ->assertSee('Laboratorio musicale · Potenziamento · Ripetizione 2 · Gruppo A')
        ->assertDontSee('Matematica');
    expect($board->viewData('repetitionOptions')->pluck('id')->all())->toBe([$first->id, $second->id]);
    expect($board->viewData('repetitionOptions')[1]['label'])->toBe('Laboratorio musicale · Potenziamento');

    $board->call('selectRepetition', $first->id)
        ->assertSet('selectedId', $first->id)
        ->assertSet('repetitionSearch', 'Laboratorio musicale · Potenziamento · Ripetizione 2 · Gruppo A');
    expect($board->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$assignment->id]);
    $board->call('openSlot', $slot->id)->assertSet('showEditor', true)
        ->set('repetitionSearch', 'mat')
        ->assertSet('selectedId', null)->assertSet('showEditor', false)
        ->assertSee('Matematica · Rinforzo · Ripetizione 3 · Musicale')
        ->call('selectRepetition', $other->id)
        ->call('restoreRepetitionSearch')
        ->assertSet('repetitionSearch', 'Matematica · Rinforzo · Ripetizione 3 · Musicale')
        ->set('repetitionSearch', 'inesistente')->assertSee('Nessuna ripetizione trovata')
        ->call('restoreRepetitionSearch')->assertSet('repetitionSearch', '')
        ->set('view', 'teachers')->assertSet('selectedId', null)->assertSet('repetitionSearch', '')
        ->call('selectRepetition', $first->id)->assertNotFound();
});

it('shows Saturday only when a Saturday slot is configured', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')
        ->set('view', 'teachers')
        ->set('selectedId', $teacher->id)
        ->assertSee('Lunedì')
        ->assertSee('Venerdì')
        ->assertDontSee('Sabato');

    $saturday = ScheduleSlot::factory()->create(['day_of_week' => 6, 'slot_number' => 2, 'start_time' => '10:00:00', 'end_time' => '11:00:00']);
    $board->refresh()
        ->assertSee('Sabato')
        ->assertSee('10:00–11:00')
        ->assertSee('Assegna ripetizione: Sabato 10:00–11:00');

    $saturday->delete();
    $board->refresh()->assertDontSee('Sabato');
});

it('shows only assigned teachers and a clear message when the classroom is missing', function () {
    $primaryTeacher = User::factory()->create(['name' => 'Laura', 'surname' => 'Verdi']);
    $secondaryTeacher = User::factory()->create(['name' => 'Paolo', 'surname' => 'Neri']);
    $repetition = ActivityRepetition::factory()->create();
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $wednesday = ScheduleSlot::factory()->create(['day_of_week' => 3, 'slot_number' => 1]);
    $room = Classroom::create(['internal_id' => 'A1', 'description' => 'Laboratorio']);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $monday->id, 'user_id' => $primaryTeacher->id, 'secondary_user_id' => $secondaryTeacher->id, 'classroom_id' => $room->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $tuesday->id, 'user_id' => $primaryTeacher->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $wednesday->id, 'secondary_user_id' => $secondaryTeacher->id]);

    Livewire::actingAs($this->admin)->test('pages::schedule.index')
        ->set('view', 'repetitions')
        ->set('selectedId', $repetition->id)
        ->assertSeeHtml('<span>Verdi Laura · Neri Paolo</span>')
        ->assertSeeHtml('<span>Verdi Laura</span>')
        ->assertSeeHtml('<span>Neri Paolo</span>')
        ->assertSeeHtml('<span>Laboratorio (A1)</span>')
        ->assertSeeHtml('<span>Aula non assegnata</span>')
        ->assertDontSee('Docenti:')
        ->assertDontSee('Nessun secondo docente')
        ->assertDontSee('Aula:');
});

it('shows compact slot totals and searchable details in the default summary', function () {
    $teacher = User::factory()->create(['name' => 'Laura', 'surname' => 'Verdi']);
    $room = Classroom::create(['internal_id' => 'A1', 'description' => 'Laboratorio']);
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $math = Activity::factory()->create(['title' => 'Matematica', 'user_id' => $teacher->id]);
    $science = Activity::factory()->create(['title' => 'Scienze']);
    $mathGroup = ActivityRepetition::factory()->create(['activity_id' => $math->id, 'name' => 'Gruppo A', 'max_students' => 12]);
    $scienceGroup = ActivityRepetition::factory()->create(['activity_id' => $science->id, 'name' => 'Gruppo B', 'max_students' => 18]);
    $first = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $mathGroup->id, 'schedule_slot_id' => $monday->id, 'classroom_id' => $room->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $scienceGroup->id, 'schedule_slot_id' => $monday->id]);
    $other = ActivityRepetitionSlot::factory()->create(['schedule_slot_id' => $tuesday->id]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')
        ->assertSet('view', 'summary')
        ->assertSee('2 potenziamento (0/30)')
        ->assertSee('0 rinforzo (0/0)')
        ->assertSee('30 posti selezionabili')
        ->assertSee('1 assegnazione incompleta')
        ->assertDontSee('Matematica')
        ->call('openDetails', $monday->id)
        ->assertSet('showDetails', true)
        ->assertSee('Lunedì · 08:00–09:00')
        ->assertSee('Matematica')->assertSee('Scienze')
        ->assertSee('Verdi Laura')->assertSee('Laboratorio (A1)')
        ->assertSee('Docente non assegnato')->assertSee('Aula non assegnata')
        ->set('detailsSearch', 'verdi')
        ->assertSee('Matematica')->assertDontSee('Scienze')
        ->set('detailsSearch', 'inesistente')
        ->assertSee('Nessuna attività trovata.');

    expect(fn () => $board->call('openAssignment', $other->id))->toThrow(ModelNotFoundException::class);
    $board->set('detailsSearch', '')
        ->call('openAssignment', $first->id)
        ->assertSet('showDetails', false)
        ->assertSet('showEditor', true)
        ->assertSet('editorAssignmentId', $first->id);
    $mathGroup->update(['max_students' => 14]);
    $board->dispatch('schedule-updated')
        ->assertSet('showEditor', false)
        ->assertSee('32 posti selezionabili')
        ->call('openDetails', $tuesday->id)
        ->assertSet('detailsSearch', '')
        ->call('openSlot', $tuesday->id)
        ->assertSet('showDetails', false)
        ->assertSet('showEditor', true)
        ->assertSee('Nuova assegnazione')
        ->set('editorRepetitionId', $mathGroup->id)
        ->assertSee('Assegna uno slot');
});

it('counts incomplete assignments when a classroom or both teachers are missing', function () {
    $teacher = User::factory()->create();
    $room = Classroom::create(['description' => 'Aula A']);
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $emptySlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    ActivityRepetitionSlot::factory()->create(['schedule_slot_id' => $slot->id, 'user_id' => $teacher->id]);
    ActivityRepetitionSlot::factory()->create(['schedule_slot_id' => $slot->id, 'classroom_id' => $room->id]);
    ActivityRepetitionSlot::factory()->create(['schedule_slot_id' => $slot->id, 'secondary_user_id' => $teacher->id, 'classroom_id' => $room->id]);

    Livewire::actingAs($this->admin)->test('pages::schedule.index')
        ->assertSee('3 potenziamento (0/60)')
        ->assertSee('2 assegnazioni incomplete')
        ->assertSee('0 potenziamento (0/0)')
        ->assertSee('0 posti selezionabili')
        ->call('openDetails', $emptySlot->id)
        ->assertSee('Nessuna attività assegnata a questo slot.')
        ->set('showDetails', false)
        ->assertSet('detailsSlotId', null);
});

it('counts enrollments by activity type, available enrichment places and distinct unassigned students per slot', function () {
    $students = User::factory()->count(4)->create();
    $students->each(fn (User $student) => $student->assignRole('student'));
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $enrichment = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $remedial = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $fullGroup = ActivityRepetition::factory()->create(['activity_id' => $enrichment->id, 'max_students' => 2]);
    $availableGroup = ActivityRepetition::factory()->create(['activity_id' => $enrichment->id, 'max_students' => 4]);
    $remedialGroup = ActivityRepetition::factory()->create(['activity_id' => $remedial->id, 'max_students' => 10]);
    $fullGroup->students()->attach($students->take(3)->modelKeys());
    $availableGroup->students()->attach($students[0]->id);
    $remedialGroup->students()->attach([$students[1]->id, $this->admin->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $fullGroup->id, 'schedule_slot_id' => $monday->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $availableGroup->id, 'schedule_slot_id' => $monday->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $remedialGroup->id, 'schedule_slot_id' => $monday->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $remedialGroup->id, 'schedule_slot_id' => $tuesday->id]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')
        ->assertSeeInOrder([
            '2 potenziamento (4/6)',
            '1 rinforzo (2/10)',
            '3 posti selezionabili',
            '1 studente da allocare',
            '0 potenziamento (0/0)',
            '1 rinforzo (2/10)',
            '3 studenti da allocare',
        ]);

    $availableGroup->students()->attach($students[3]->id);
    $board->refresh()
        ->assertSee('2 potenziamento (5/6)')
        ->assertSee('2 posti selezionabili')
        ->assertSee('0 studenti da allocare');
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

it('links to the correct student management page when editing an assignment', function (ActivityType $type, string $view, string $routePrefix) {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $room = Classroom::create(['description' => 'Aula A']);
    $activity = Activity::factory()->create(['activity_type' => $type, 'user_id' => $teacher->id]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $slot = ScheduleSlot::factory()->create();
    $assignment = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id, 'classroom_id' => $room->id]);
    $url = route($routePrefix.'.repetitions.students', [$activity, $repetition]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')
        ->set('view', $view);
    if ($view === 'summary') {
        $board->call('openDetails', $slot->id);
    } else {
        $board->set('selectedId', match ($view) {
            'teachers' => $teacher->id,
            'classrooms' => $room->id,
            'repetitions' => $repetition->id,
        });
    }

    $board->call('openAssignment', $assignment->id)
        ->assertSee('Gestisci studenti')
        ->assertSee($url);
    $this->actingAs($this->admin)->get($url)->assertOk();
})->with([
    'summary enrichment' => [ActivityType::ENRICHMENT, 'summary', 'enrichment-activities'],
    'teacher remedial' => [ActivityType::REMEDIAL, 'teachers', 'remedial-activities'],
    'classroom enrichment' => [ActivityType::ENRICHMENT, 'classrooms', 'enrichment-activities'],
    'repetition remedial' => [ActivityType::REMEDIAL, 'repetitions', 'remedial-activities'],
]);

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
    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('view', 'teachers')->set('selectedId', $teacher->id);
    $this->admin->removeRole('admin');
    $board->call('openSlot', $slot->id)->assertForbidden();
});

it('shows an individual student schedule and assigns a scheduled repetition across all of its slots', function () {
    $profile = StudentProfile::factory()->create();
    $profile->user->update(['name' => 'Ada', 'surname' => 'Rossi']);
    $other = User::factory()->create(['name' => 'Bice', 'surname' => 'Verdi']);
    $other->assignRole('student');
    $teacher = User::factory()->create(['name' => 'Mario', 'surname' => 'Docente']);
    $teacher->assignRole('teacher');
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $activity = Activity::factory()->create(['title' => 'Laboratorio']);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'name' => 'Gruppo A', 'max_students' => 1]);
    $repetition->students()->attach($other->id);
    $first = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $monday->id]);
    $second = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $tuesday->id]);
    DB::table('activity_assignment_requests')->insert(['user_id' => $profile->user_id, 'schedule_slot_id' => $monday->id]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')
        ->assertSeeInOrder(['Docenti', 'Studenti', 'Aule'])
        ->set('view', 'students')
        ->assertSee('Ada Rossi')->assertSee('Bice Verdi')->assertDontSee('Mario Docente')
        ->set('selectedId', $profile->user_id)
        ->assertDontSee('Laboratorio')->assertSee('In attesa di assegnazione')
        ->call('openSlot', $monday->id)
        ->assertSee('Laboratorio')->assertSee('1 / 1 posti')->assertSee('Martedì')
        ->call('assignStudent', $repetition->id)->assertHasNoErrors()->assertSet('showEditor', false)
        ->assertSee('Laboratorio')->assertSee('Gruppo A')->assertDontSee('In attesa di assegnazione');
    expect($board->viewData('assignmentsBySlot')->flatten()->pluck('id')->all())->toBe([$first->id, $second->id]);
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $repetition->id, 'origin' => EnrollmentOrigin::STAFF->value]);
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $profile->user_id, 'schedule_slot_id' => $monday->id]);
});

it('rejects invalid and conflicting student schedule assignments', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $overlap = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 2, 'start_time' => '08:30:00', 'end_time' => '09:30:00']);
    $elsewhere = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $assigned = ActivityRepetition::factory()->create();
    $assigned->students()->attach($student);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $assigned->id, 'schedule_slot_id' => $overlap->id]);
    $conflicting = ActivityRepetition::factory()->create();
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $conflicting->id, 'schedule_slot_id' => $slot->id]);
    $wrongSlot = ActivityRepetition::factory()->create();
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $wrongSlot->id, 'schedule_slot_id' => $elsewhere->id]);
    $incompatible = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['track_group' => TrackGroup::BIENNIO])->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $incompatible->id, 'schedule_slot_id' => $slot->id]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('view', 'students')->set('selectedId', $student->id)
        ->call('openSlot', $slot->id)
        ->call('assignStudent', $wrongSlot->id)->assertHasErrors('selection')
        ->call('assignStudent', $incompatible->id)->assertHasErrors('selection')
        ->call('assignStudent', $conflicting->id)->assertHasErrors('selection');
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $conflicting->id]);
    $board->set('selectedId', $this->admin->id)->call('openSlot', $slot->id)->assertNotFound();
});

it('assigns remedial repetitions but prevents another repetition for the same subject', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $subject = Subject::factory()->create();
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create(['activity_id' => $activity->id, 'subject_id' => $subject->id]);
    $first = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $second = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $first->id, 'schedule_slot_id' => $monday->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $second->id, 'schedule_slot_id' => $tuesday->id]);

    $board = Livewire::actingAs($this->admin)->test('pages::schedule.index')->set('view', 'students')->set('selectedId', $student->id)
        ->call('openSlot', $monday->id)->call('assignStudent', $first->id)->assertHasNoErrors()
        ->call('openSlot', $tuesday->id)->call('assignStudent', $second->id)->assertHasErrors('selection');
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $first->id]);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $second->id]);
    $this->admin->removeRole('admin');
    $board->call('assignStudent', $second->id)->assertForbidden();
});
