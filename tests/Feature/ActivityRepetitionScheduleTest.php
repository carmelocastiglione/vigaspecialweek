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

it('manages and displays scheduled slots for both activity types', function (ActivityType $type, string $prefix) {
    $teacher = User::factory()->create(['name' => 'Laura', 'surname' => 'Verdi']);
    $teacher->assignRole('teacher');
    $secondaryTeacher = User::factory()->create(['name' => 'Paolo', 'surname' => 'Neri']);
    $secondaryTeacher->assignRole('teacher');
    $activity = Activity::factory()->create(['activity_type' => $type, 'title' => 'Attività scelta']);
    $repetition = ActivityRepetition::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
    ]);
    $room = Classroom::create(['description' => 'Aula A']);
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    $second = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1, 'start_time' => '11:00:00', 'end_time' => '12:00:00']);

    $this->actingAs($this->admin)->get(route($prefix.'.repetitions', $activity))
        ->assertSee(route($prefix.'.repetitions.schedule', [$activity, $repetition]))->assertSee('Gestisci orario');
    $this->get(route($prefix.'.repetitions.schedule', [$activity, $repetition]))
        ->assertOk()->assertSee('Attività scelta')->assertSee(route($prefix.'.repetitions', $activity));

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', [
        'activityType' => $type, 'activity' => $activity, 'repetition' => $repetition,
    ])->assertSet('teacherId', null)->assertSet('secondaryTeacherId', null)
        ->set('scheduleSlotId', $slot->id)->set('classroomId', $room->id)->call('save')->assertHasNoErrors()
        ->assertSee('Aula A')->assertSee('Laura Verdi')->assertSee('Paolo Neri');
    $assignment = $repetition->repetitionSlots()->firstOrFail();
    $this->assertDatabaseHas('activity_repetition_slots', [
        'id' => $assignment->id,
        'schedule_slot_id' => $slot->id,
        'classroom_id' => $room->id,
        'user_id' => null,
        'secondary_user_id' => null,
    ]);
    expect($assignment->effectiveTeacher()->is($teacher))->toBeTrue()
        ->and($assignment->effectiveSecondaryTeacher()->is($secondaryTeacher))->toBeTrue();
    $this->get(route($prefix.'.repetitions', $activity))->assertSee('Lunedì')->assertSee('09:00–10:00');
    $component->call('edit', $assignment->id)->set('scheduleSlotId', $second->id)->set('teacherId', $teacher->id)->call('save')->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetition_slots', [
        'id' => $assignment->id,
        'schedule_slot_id' => $second->id,
        'user_id' => $teacher->id,
        'secondary_user_id' => null,
    ]);
    $component->call('delete', $assignment->id);
    $this->assertModelMissing($assignment);
})->with([
    'rinforzo' => [ActivityType::REMEDIAL, 'remedial-activities'],
    'potenziamento' => [ActivityType::ENRICHMENT, 'enrichment-activities'],
]);

it('shows classroom descriptions and optional internal identifiers in the assignment form', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    ScheduleSlot::factory()->create();
    Classroom::create(['internal_id' => 'A-101', 'description' => 'Descrizione con codice']);
    Classroom::create(['internal_id' => null, 'description' => 'Aula senza codice']);
    Classroom::create(['internal_id' => '', 'description' => 'Aula con codice vuoto']);

    $this->actingAs($this->admin)->get(route('remedial-activities.repetitions.schedule', [$activity, $repetition]))
        ->assertOk()->assertSee('Descrizione con codice (A-101)')->assertSee('Aula senza codice')->assertSee('Aula con codice vuoto')
        ->assertDontSee('Aula senza codice (')->assertDontSee('Aula con codice vuoto (');
});

it('inherits activity and repetition teachers until an override is saved', function () {
    $activityTeacher = User::factory()->create();
    $activityTeacher->assignRole('teacher');
    $activitySecondaryTeacher = User::factory()->create();
    $activitySecondaryTeacher->assignRole('teacher');
    $updatedActivityTeacher = User::factory()->create();
    $updatedActivityTeacher->assignRole('teacher');
    $updatedActivitySecondaryTeacher = User::factory()->create();
    $updatedActivitySecondaryTeacher->assignRole('teacher');
    $repetitionTeacher = User::factory()->create();
    $repetitionTeacher->assignRole('teacher');
    $repetitionSecondaryTeacher = User::factory()->create();
    $repetitionSecondaryTeacher->assignRole('teacher');
    $slotTeacher = User::factory()->create();
    $slotTeacher->assignRole('teacher');
    $slotSecondaryTeacher = User::factory()->create();
    $slotSecondaryTeacher->assignRole('teacher');

    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'user_id' => $activityTeacher->id,
        'secondary_user_id' => $activitySecondaryTeacher->id,
    ]);
    $repetition = ActivityRepetition::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => null,
        'secondary_user_id' => null,
    ]);
    $assignment = ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $repetition->id,
        'user_id' => null,
        'secondary_user_id' => null,
    ]);

    expect($assignment->effectiveTeacher()->is($activityTeacher))->toBeTrue()
        ->and($assignment->effectiveSecondaryTeacher()->is($activitySecondaryTeacher))->toBeTrue();

    $activity->update([
        'user_id' => $updatedActivityTeacher->id,
        'secondary_user_id' => $updatedActivitySecondaryTeacher->id,
    ]);
    $repetition->refresh();
    $assignment->refresh();

    expect($assignment->effectiveTeacher()->is($updatedActivityTeacher))->toBeTrue()
        ->and($assignment->effectiveSecondaryTeacher()->is($updatedActivitySecondaryTeacher))->toBeTrue();

    $repetition->update([
        'user_id' => $repetitionTeacher->id,
        'secondary_user_id' => $repetitionSecondaryTeacher->id,
    ]);
    $assignment->refresh();

    expect($assignment->effectiveTeacher()->is($repetitionTeacher))->toBeTrue()
        ->and($assignment->effectiveSecondaryTeacher()->is($repetitionSecondaryTeacher))->toBeTrue();

    $assignment->update([
        'user_id' => $slotTeacher->id,
        'secondary_user_id' => $slotSecondaryTeacher->id,
    ]);

    expect($assignment->fresh()->effectiveTeacher()->is($slotTeacher))->toBeTrue()
        ->and($assignment->fresh()->effectiveSecondaryTeacher()->is($slotSecondaryTeacher))->toBeTrue();
});

it('orders classroom options by internal identifier or description when missing', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    ScheduleSlot::factory()->create();
    Classroom::create(['internal_id' => 'zeta', 'description' => 'Prima descrizione']);
    Classroom::create(['internal_id' => 'Alfa', 'description' => 'Ultima descrizione']);
    Classroom::create(['internal_id' => null, 'description' => 'Beta']);
    Classroom::create(['internal_id' => ' ', 'description' => 'gamma']);

    $this->actingAs($this->admin)->get(route('remedial-activities.repetitions.schedule', [$activity, $repetition]))
        ->assertOk()->assertSeeInOrder(['Ultima descrizione (Alfa)', 'Beta', 'gamma', 'Prima descrizione (zeta)']);
});

it('shows classroom descriptions and optional internal identifiers in assigned slots', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $withCode = Classroom::create(['internal_id' => 'A-101', 'description' => 'Descrizione con codice']);
    $withoutCode = Classroom::create(['internal_id' => '', 'description' => 'Aula senza codice']);

    foreach ([$withCode->id, $withoutCode->id, null] as $classroomId) {
        ActivityRepetitionSlot::factory()->create([
            'activity_repetition_id' => $repetition->id,
            'classroom_id' => $classroomId,
        ]);
    }

    $this->actingAs($this->admin)->get(route('remedial-activities.repetitions.schedule', [$activity, $repetition]))
        ->assertOk()->assertSee('Descrizione con codice (A-101)')->assertSee('Aula senza codice')
        ->assertSee('Non assegnata')->assertDontSee('Aula senza codice (');
});

it('requires confirmation of overlapping room, effective teacher and students and rechecks changes', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $secondaryTeacher = User::factory()->create();
    $secondaryTeacher->assignRole('teacher');
    $otherPrimaryTeacher = User::factory()->create();
    $otherPrimaryTeacher->assignRole('teacher');
    $student = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    $room = Classroom::create(['description' => 'Aula A']);
    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
    ]);
    $repetition = ActivityRepetition::factory()->create([
        'activity_id' => $activity->id,
    ]);
    $repetition->students()->attach($student);
    $other = ActivityRepetition::factory()->create([
        'user_id' => $otherPrimaryTeacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
    ]);
    $other->students()->attach($student);
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    $overlap = ScheduleSlot::factory()->create(['day_of_week' => 1, 'start_time' => '09:30:00', 'end_time' => '10:30:00']);
    $existing = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $other->id, 'schedule_slot_id' => $overlap->id, 'classroom_id' => $room->id]);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
    ])->set('scheduleSlotId', $slot->id)->set('classroomId', $room->id)->call('save')
        ->assertSee('Conferma necessaria')->assertSee('aula')->assertSee('docente')->assertSee('Rossi Mario');
    expect($repetition->repetitionSlots()->count())->toBe(0);

    $replacementPrimaryTeacher = User::factory()->create();
    $replacementSecondaryTeacher = User::factory()->create();
    $existing->update([
        'user_id' => $replacementPrimaryTeacher->id,
        'secondary_user_id' => $replacementSecondaryTeacher->id,
    ]);
    $component->call('confirmSave')->assertSee('Conferma necessaria');
    expect($repetition->repetitionSlots()->count())->toBe(0);
    $component->call('confirmSave')->assertHasNoErrors();
    expect($repetition->repetitionSlots()->count())->toBe(1);
});

it('uses the slot teacher override and ignores adjoining or differently scheduled slots', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $override = User::factory()->create();
    $override->assignRole('teacher');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'user_id' => $teacher->id]);
    $other = ActivityRepetition::factory()->create(['user_id' => $teacher->id]);
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    $adjoining = ScheduleSlot::factory()->create(['day_of_week' => 1, 'start_time' => '10:00:00', 'end_time' => '11:00:00']);
    $anotherDay = ScheduleSlot::factory()->create(['day_of_week' => 2, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $other->id, 'schedule_slot_id' => $adjoining->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $other->id, 'schedule_slot_id' => $anotherDay->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $other->id, 'schedule_slot_id' => $slot->id, 'user_id' => $override->id]);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
    ])->set('scheduleSlotId', $slot->id)->call('save')->assertHasNoErrors();
    expect($repetition->repetitionSlots()->count())->toBe(1);
    $assignment = $repetition->repetitionSlots()->firstOrFail();
    $component->call('edit', $assignment->id)->set('teacherId', $override->id)->call('save')
        ->assertSee('Conferma necessaria')->assertSee('docente');
    expect($assignment->fresh()->user_id)->toBeNull();
    $component->call('confirmSave')->assertHasNoErrors();
    expect($assignment->fresh()->user_id)->toBe($override->id);
});

it('requires confirmation before changing a closed register and preserves its data', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $assignment = ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $repetition->id, 'registered_at' => now(), 'topic' => 'Algebra', 'note' => 'Nota',
    ]);
    $room = Classroom::create(['description' => 'Aula B']);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
    ])->assertSee('Registro chiuso')->assertSee('saranno eliminati i suoi dati')
        ->call('edit', $assignment->id)->set('classroomId', $room->id)->call('save')->assertSee('registro di questo slot è chiuso');
    expect($assignment->fresh()->classroom_id)->toBeNull();
    $component->call('confirmSave')->assertHasNoErrors();
    expect($assignment->fresh()->classroom_id)->toBe($room->id)
        ->and($assignment->fresh()->topic)->toBe('Algebra')
        ->and($assignment->fresh()->note)->toBe('Nota')
        ->and($assignment->fresh()->registered_at)->not->toBeNull();
});

it('validates assignments and isolates activity and repetition access', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $other = ActivityRepetitionSlot::factory()->create();
    $assignment = ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id]);
    $student = User::factory()->create();
    $student->assignRole('student');
    $url = route('remedial-activities.repetitions.schedule', [$activity, $repetition]);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($student)->get($url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('enrichment-activities.repetitions.schedule', [$activity, $repetition]))->assertNotFound();
    $this->get(route('remedial-activities.repetitions.schedule', [$activity, $other->activityRepetition]))->assertNotFound();
    $params = ['activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition];
    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', $params)
        ->set('scheduleSlotId', $assignment->schedule_slot_id)->set('teacherId', $student->id)->set('classroomId', 999999)
        ->call('save')->assertHasErrors(['scheduleSlotId' => 'unique', 'teacherId' => 'exists', 'classroomId' => 'exists']);
    $component->set('scheduleSlotId', 999999)->set('teacherId', null)->set('classroomId', null)
        ->call('save')->assertHasErrors(['scheduleSlotId' => 'exists']);
    expect(fn () => $component->call('edit', $other->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', $params)->call('delete', $other->id))->toThrow(ModelNotFoundException::class);
    $this->assertModelExists($other);
});

it('reauthorizes later schedule actions', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $slot = ScheduleSlot::factory()->create();
    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-schedule', [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
    ])->set('scheduleSlotId', $slot->id);
    $this->admin->removeRole('admin');
    $component->call('save')->assertForbidden();
    expect($repetition->repetitionSlots()->count())->toBe(0);
});
