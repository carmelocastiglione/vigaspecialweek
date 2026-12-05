<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\RemedialActivity;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('allows admins to search, assign and remove students, including over capacity and in multiple repetitions', function (ActivityType $type, string $prefix) {
    $activity = Activity::factory()->create(['activity_type' => $type, 'title' => 'Attività scelta']);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'name' => 'Gruppo A', 'max_students' => 1]);
    $other = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $first = StudentProfile::factory()->create();
    $first->user->update(['name' => 'Mario', 'surname' => 'Rossi']);
    $second = User::factory()->create(['name' => 'Maria', 'surname' => 'Verdi']);
    $second->assignRole('student');
    $teacher = User::factory()->create(['name' => 'Mario', 'surname' => 'Insegnante']);
    $teacher->assignRole('teacher');
    $other->students()->attach($first->user);

    $this->actingAs($this->admin)->get(route($prefix.'.repetitions', $activity))
        ->assertSee(route($prefix.'.repetitions.students', [$activity, $repetition]))->assertSee('Gestisci studenti');
    $this->get(route($prefix.'.repetitions.students', [$activity, $repetition]))
        ->assertOk()->assertSee('Attività scelta')->assertSee('Gruppo A')->assertSee(route($prefix.'.repetitions', $activity));

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => $type, 'activity' => $activity, 'repetition' => $repetition,
    ])->set('search', 'Mario')->assertSee('Mario')->assertSee('Rossi')->assertDontSee('Insegnante')
        ->call('addStudent', $first->user_id)->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetition_student', ['activity_repetition_id' => $repetition->id, 'user_id' => $first->user_id]);
    $this->assertDatabaseHas('activity_repetition_student', ['activity_repetition_id' => $other->id, 'user_id' => $first->user_id]);

    $component->set('search', 'Maria')->call('addStudent', $second->id)->assertHasNoErrors()
        ->assertSee('2 / 1')->assertSee('oltre la capienza');
    $this->assertDatabaseHas('activity_repetition_student', ['activity_repetition_id' => $repetition->id, 'user_id' => $second->id]);
    $component->call('removeStudent', $first->user_id)->assertHasNoErrors();
    $this->assertDatabaseMissing('activity_repetition_student', ['activity_repetition_id' => $repetition->id, 'user_id' => $first->user_id]);
    $this->assertDatabaseHas('activity_repetition_student', ['activity_repetition_id' => $other->id, 'user_id' => $first->user_id]);
})->with([
    'rinforzo' => [ActivityType::REMEDIAL, 'remedial-activities'],
    'potenziamento' => [ActivityType::ENRICHMENT, 'enrichment-activities'],
]);

it('highlights recommendations for the same subject without creating assignments', function () {
    $subject = Subject::factory()->create();
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create(['activity_id' => $activity->id, 'subject_id' => $subject->id]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $recommended = StudentProfile::factory()->create();
    $recommended->user->update(['name' => 'Anna', 'surname' => 'Bianchi']);
    $other = StudentProfile::factory()->create(['school_class_id' => $recommended->school_class_id]);
    $other->user->update(['name' => 'Anna', 'surname' => 'Verdi']);
    $teacher = TeacherProfile::factory()->create();
    $assignment = $teacher->teachingAssignments()->create(['school_class_id' => $recommended->school_class_id, 'subject_id' => $subject->id]);
    $assignment->recommendedStudents()->attach($recommended->id);
    $differentSubject = $teacher->teachingAssignments()->create(['school_class_id' => $recommended->school_class_id, 'subject_id' => Subject::factory()->create()->id]);
    $differentSubject->recommendedStudents()->attach($other->id);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
    ])->set('search', 'Anna')->assertSee('Segnalato per questa materia');
    $candidates = $component->viewData('candidates')->keyBy('id');
    expect((bool) $candidates[$recommended->user_id]->recommended_for_subject)->toBeTrue()
        ->and((bool) $candidates[$other->user_id]->recommended_for_subject)->toBeFalse();
    expect($repetition->students()->count())->toBe(0);
    $component->call('addStudent', $recommended->user_id)->assertHasNoErrors();
    $assigned = $component->viewData('students')->keyBy('id');
    expect((bool) $assigned[$recommended->user_id]->recommended_for_subject)->toBeTrue();
    expect($assignment->recommendedStudents()->count())->toBe(1);
});

it('paginates available students and searches by name and class', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $students = StudentProfile::factory()->count(17)->create();
    $target = $students->first();
    $target->user->update(['name' => 'Carla', 'surname' => 'Rossi']);
    $target->schoolClass->update(['description' => 'Classe unica']);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
    ]);
    expect($component->viewData('candidates')->total())->toBe(17);
    $component->call('setPage', 2, 'candidatesPage')->set('search', 'Rossi Carla');
    expect($component->viewData('candidates')->pluck('id')->all())->toBe([$target->user_id]);
    $component->set('search', 'Classe unica');
    expect($component->viewData('candidates')->pluck('id')->all())->toBe([$target->user_id]);
    $component->assertSee('Per evidenziare le segnalazioni, specifica la materia');
});

it('rejects unauthorized users, invalid students, duplicate assignments and mismatched repetitions', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $otherActivity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $otherRepetition = ActivityRepetition::factory()->create(['activity_id' => $otherActivity->id]);
    $student = StudentProfile::factory()->create();
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $parameters = ['activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition];

    $url = route('enrichment-activities.repetitions.students', [$activity, $repetition]);
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($student->user)->get($url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('enrichment-activities.repetitions.students', [$activity, $otherRepetition]))->assertNotFound();
    $this->get(route('remedial-activities.repetitions.students', [$activity, $repetition]))->assertNotFound();

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', $parameters)
        ->call('addStudent', $teacher->id)->assertHasErrors('student')
        ->call('addStudent', $student->user_id)->assertHasNoErrors()
        ->call('addStudent', $student->user_id)->assertHasErrors('student');
    expect($repetition->students()->count())->toBe(1);
    $component->call('removeStudent', $teacher->id)->assertHasErrors('student');
    expect($repetition->students()->count())->toBe(1);
});

it('rechecks administrator authorization before assigning a student', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $student = StudentProfile::factory()->create();
    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
    ]);
    $this->admin->removeRole('admin');

    $component->call('addStudent', $student->user_id)->assertForbidden();
    expect($repetition->students()->count())->toBe(0);
});
