<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'title' => 'Matematica',
        'max_students' => 15,
        'repetitions' => 4,
    ]);
});

it('links to and displays only repetitions of the selected remedial activity', function () {
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $this->activity->id, 'name' => 'Gruppo A']);
    ActivityRepetition::factory()->create(['name' => 'Altro gruppo']);
    $enrichment = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);

    $this->actingAs($this->admin)->get(route('remedial-activities.index'))
        ->assertSee(route('remedial-activities.repetitions', $this->activity));
    $this->get(route('enrichment-activities.index'))
        ->assertSee(route('enrichment-activities.repetitions', $enrichment))
        ->assertDontSee(route('remedial-activities.repetitions', $enrichment));
    $this->get(route('remedial-activities.repetitions', $this->activity))
        ->assertOk()->assertSee('Matematica')->assertSee('Gruppo A')->assertDontSee('Altro gruppo');

    Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->assertSet('maxStudents', 15)
        ->call('edit', $repetition->id)
        ->assertSet('name', 'Gruppo A');
});

it('keeps repetition teacher overrides empty and advances the number after creation', function () {
    $teacher = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    $teacher->assignRole('teacher');
    $secondaryTeacher = User::factory()->create(['name' => 'Lucia', 'surname' => 'Bianchi']);
    $secondaryTeacher->assignRole('teacher');
    $this->activity->update(['user_id' => $teacher->id, 'secondary_user_id' => $secondaryTeacher->id]);
    ActivityRepetition::factory()->create(['repetition' => 20]);

    $this->actingAs($this->admin)->get(route('remedial-activities.repetitions', $this->activity))
        ->assertSee("Se lasci vuoto, viene ereditato dall'attività: Mario Rossi.", false)
        ->assertSee("Se lasci vuoto, viene ereditato dall'attività: Lucia Bianchi.", false);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->assertSet('number', 1)->assertSet('teacherId', null)
        ->assertSet('secondaryTeacherId', null)
        ->call('save')->assertHasNoErrors()
        ->assertSet('number', 2)->assertSet('teacherId', null)->assertSet('secondaryTeacherId', null);

    $this->assertDatabaseHas('activity_repetitions', [
        'activity_id' => $this->activity->id, 'repetition' => 1, 'user_id' => null, 'secondary_user_id' => null,
    ]);
    $created = $this->activity->activityRepetitions()->where('repetition', 1)->firstOrFail();
    expect($created->effectiveTeacher()->is($teacher))->toBeTrue()
        ->and($created->effectiveSecondaryTeacher()->is($secondaryTeacher))->toBeTrue();

    $component->call('save')->assertHasNoErrors()->assertSet('number', 3);
});

it('uses the highest number and restores creation defaults after editing and deletion', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $this->activity->update(['user_id' => $teacher->id]);
    $first = ActivityRepetition::factory()->create(['activity_id' => $this->activity->id, 'repetition' => 1]);
    $third = ActivityRepetition::factory()->create(['activity_id' => $this->activity->id, 'repetition' => 3]);
    ActivityRepetition::factory()->create(['activity_id' => $this->activity->id, 'repetition' => null]);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->assertSet('number', 4)->assertSet('teacherId', null)
        ->call('edit', $first->id)->assertSet('number', 1)->assertSet('teacherId', null)
        ->call('cancelEdit')->assertSet('number', 4)->assertSet('teacherId', null)
        ->call('delete', $third->id)->assertSet('number', 2)
        ->set('number', 10)->call('delete', $first->id)->assertSet('number', 10);
});

it('warns when no higher number can be suggested', function () {
    ActivityRepetition::factory()->create(['activity_id' => $this->activity->id, 'repetition' => 32767]);

    Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->assertSet('number', null)
        ->assertSee('Non è disponibile un numero progressivo successivo')
        ->set('number', 1)->call('save')->assertHasNoErrors();

    $this->assertDatabaseHas('activity_repetitions', ['activity_id' => $this->activity->id, 'repetition' => 1]);
});

it('creates edits and deletes a repetition without changing the activity value', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->set('number', 1)->set('name', 'Gruppo A')->set('teacherId', $teacher->id)->set('maxStudents', 12)
        ->call('save')->assertHasNoErrors()->assertSee('Gruppo A');

    $repetition = $this->activity->activityRepetitions()->firstOrFail();
    $this->assertDatabaseHas('activity_repetitions', [
        'id' => $repetition->id, 'repetition' => 1, 'name' => 'Gruppo A', 'user_id' => $teacher->id, 'max_students' => 12,
    ]);

    $component->call('edit', $repetition->id)->call('save')->assertHasNoErrors();
    $component->call('edit', $repetition->id)->set('number', 2)->set('name', 'Gruppo B')
        ->set('teacherId', null)->set('maxStudents', 10)->call('save')->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetitions', [
        'id' => $repetition->id, 'repetition' => 2, 'name' => 'Gruppo B', 'user_id' => null, 'max_students' => 10,
    ]);

    $component->call('delete', $repetition->id)->assertHasNoErrors();
    $this->assertModelMissing($repetition);
    expect($this->activity->fresh()->repetitions)->toBe(4);
});

it('validates numbers within an activity and rejects invalid teachers and capacities', function () {
    ActivityRepetition::factory()->create(['activity_id' => $this->activity->id, 'repetition' => 1]);
    $student = User::factory()->create();
    $student->assignRole('student');

    Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->set('number', 1)->set('teacherId', $student->id)->set('maxStudents', -1)
        ->call('save')->assertHasErrors(['number' => 'unique', 'teacherId' => 'exists', 'maxStudents' => 'min']);

    expect($this->activity->activityRepetitions()->count())->toBe(1);

    $other = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $other])
        ->set('number', 1)->call('save')->assertHasNoErrors();
    expect($other->activityRepetitions()->count())->toBe(1);
});

it('prevents deletion when students or slots are linked', function (string $linked) {
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $this->activity->id]);
    if ($linked === 'student') {
        $repetition->students()->attach(User::factory()->create());
    } else {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id]);
    }

    Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->call('delete', $repetition->id);

    $this->assertModelExists($repetition);
    expect($linked === 'student' ? $repetition->students()->count() : $repetition->repetitionSlots()->count())->toBe(1);
})->with(['student', 'slot']);

it('rechecks the administrator role on subsequent actions', function () {
    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->set('name', 'Non autorizzata');
    $this->admin->removeRole('admin');

    $component->call('save')->assertForbidden();
    $this->assertDatabaseMissing('activity_repetitions', ['name' => 'Non autorizzata']);
});

it('rejects access to other activities and unauthorized users', function () {
    $enrichment = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $other = ActivityRepetition::factory()->create();
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->get(route('remedial-activities.repetitions', $this->activity))->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('remedial-activities.repetitions', $this->activity))->assertForbidden();
    Livewire::actingAs($student)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])->assertForbidden();
    $this->actingAs($this->admin)->get(route('remedial-activities.repetitions', $enrichment))->assertNotFound();

    expect(fn () => Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->call('edit', $other->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => Livewire::actingAs($this->admin)->test('pages::activities.repetitions', ['activityType' => ActivityType::REMEDIAL, 'activity' => $this->activity])
        ->call('delete', $other->id))->toThrow(ModelNotFoundException::class);
    $this->assertModelExists($other);
});

it('manages enrichment repetitions with the same defaults and activity isolation', function () {
    $teacher = User::factory()->create(['name' => 'Laura', 'surname' => 'Verdi']);
    $teacher->assignRole('teacher');
    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::ENRICHMENT, 'title' => 'Musica', 'user_id' => $teacher->id, 'max_students' => 17,
    ]);
    $existing = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'repetition' => 3, 'name' => 'Primo gruppo']);
    $other = ActivityRepetition::factory()->create(['activity_id' => $this->activity->id, 'name' => 'Altro rinforzo']);

    $this->actingAs($this->admin)->get(route('enrichment-activities.index'))
        ->assertSee(route('enrichment-activities.repetitions', $activity));
    $this->get(route('enrichment-activities.repetitions', $activity))
        ->assertOk()->assertSee('Musica')->assertSee('Primo gruppo')->assertDontSee('Altro rinforzo')
        ->assertSee('Torna ai potenziamenti')->assertSee(route('enrichment-activities.index'))
        ->assertSee("Se lasci vuoto, viene ereditato dall'attività: Laura Verdi.", false);
    $this->get(route('enrichment-activities.repetitions', $this->activity))->assertNotFound();

    $parameters = ['activityType' => ActivityType::ENRICHMENT, 'activity' => $activity];
    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetitions', $parameters)
        ->assertSet('teacherId', null)->assertSet('number', 4)->assertSet('maxStudents', 17)
        ->set('name', 'Secondo gruppo')->call('save')->assertHasNoErrors()->assertSet('number', 5);
    $created = $activity->activityRepetitions()->where('repetition', 4)->firstOrFail();
    expect($created->user_id)->toBeNull()
        ->and($created->effectiveTeacher()->is($teacher))->toBeTrue();

    $component->set('number', 3)->call('save')->assertHasErrors(['number' => 'unique']);
    $component->call('edit', $created->id)->set('name', 'Gruppo modificato')->call('save')->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetitions', ['id' => $created->id, 'name' => 'Gruppo modificato']);
    $component->call('delete', $created->id);
    $this->assertModelMissing($created);
    $this->assertModelExists($existing);

    expect(fn () => Livewire::actingAs($this->admin)->test('pages::activities.repetitions', $parameters)
        ->call('delete', $other->id))->toThrow(ModelNotFoundException::class);
    $this->assertModelExists($other);
});

it('protects enrichment repetitions from unauthorized access and deletion when in use', function (string $linked) {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    if ($linked === 'student') {
        $repetition->students()->attach(User::factory()->create());
    } else {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id]);
    }

    $student = User::factory()->create();
    $student->assignRole('student');
    $this->actingAs($student)->get(route('enrichment-activities.repetitions', $activity))->assertForbidden();
    Livewire::actingAs($student)->test('pages::activities.repetitions', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity,
    ])->assertForbidden();

    Livewire::actingAs($this->admin)->test('pages::activities.repetitions', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity,
    ])->call('delete', $repetition->id);
    $this->assertModelExists($repetition);
    expect($linked === 'student' ? $repetition->students()->count() : $repetition->repetitionSlots()->count())->toBe(1);
})->with(['student', 'slot']);
