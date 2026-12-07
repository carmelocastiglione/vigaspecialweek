<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\Track;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\RemedialActivity;
use App\Models\SchoolClass;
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
    $this->assertDatabaseHas('activity_repetition_student', ['activity_repetition_id' => $repetition->id, 'user_id' => $first->user_id, 'origin' => EnrollmentOrigin::STAFF->value]);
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

it('marks only self-selected enrollments in the assigned students list', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $chosen = StudentProfile::factory()->create();
    $chosen->user->update(['name' => 'Ada', 'surname' => 'Rossi']);
    $staff = User::factory()->create();
    $algorithm = User::factory()->create();
    $unknown = User::factory()->create();
    $repetition->students()->attach($chosen->user_id, ['origin' => EnrollmentOrigin::STUDENT->value]);
    $repetition->students()->attach($staff->id, ['origin' => EnrollmentOrigin::STAFF->value]);
    $repetition->students()->attach($algorithm->id, ['origin' => EnrollmentOrigin::ALGORITHM->value]);
    $repetition->students()->attach($unknown->id);

    $page = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
    ]);

    $chosenRow = explode('</li>', explode('wire:key="student-'.$chosen->user_id.'"', $page->html(), 2)[1], 2)[0];
    expect($chosenRow)->toContain('Rossi Ada', $chosen->schoolClass->description, 'Scelto');
    foreach ([$staff, $algorithm, $unknown] as $student) {
        $row = explode('</li>', explode('wire:key="student-'.$student->id.'"', $page->html(), 2)[1], 2)[0];
        expect($row)->not->toContain('Scelto');
    }
});

it('highlights recommendations for the same subject without creating assignments', function () {
    $subject = Subject::factory()->create();
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create(['activity_id' => $activity->id, 'subject_id' => $subject->id, 'year' => null]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $recommended = StudentProfile::factory()->create();
    $recommended->user->update(['name' => 'Anna', 'surname' => 'Zeta']);
    $other = StudentProfile::factory()->create(['school_class_id' => $recommended->school_class_id]);
    $other->user->update(['name' => 'Anna', 'surname' => 'Bianchi']);
    $teacher = TeacherProfile::factory()->create();
    $assignment = $teacher->teachingAssignments()->create(['school_class_id' => $recommended->school_class_id, 'subject_id' => $subject->id]);
    $assignment->recommendedStudents()->attach($recommended->id);
    $differentSubject = $teacher->teachingAssignments()->create(['school_class_id' => $recommended->school_class_id, 'subject_id' => Subject::factory()->create()->id]);
    $differentSubject->recommendedStudents()->attach($other->id);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL, 'activity' => $activity, 'repetition' => $repetition,
    ])->assertSet('selectedShow', 'recommended')
        ->set('search', 'Anna')
        ->assertSee('Segnalato')
        ->assertSee('Le segnalazioni per la materia sono mostrate in cima ed evidenziate');
    expect($component->viewData('candidates')->pluck('id')->all())->toBe([$recommended->user_id]);
    $candidates = $component->viewData('candidates')->keyBy('id');
    expect((bool) $candidates[$recommended->user_id]->recommended_for_subject)->toBeTrue();

    $component->call('selectAllFilteredCandidates');
    expect($component->get('selectedCandidateIds'))->toBe([$recommended->user_id]);
    $component->call('clearCandidateSelection');

    $component->set('selectedShow', 'all');
    expect($component->viewData('candidates')->pluck('id')->all())->toBe([$recommended->user_id, $other->user_id]);
    $candidates = $component->viewData('candidates')->keyBy('id');
    expect((bool) $candidates[$other->user_id]->recommended_for_subject)->toBeFalse();
    expect($repetition->students()->count())->toBe(0);
    $component->call('addStudent', $recommended->user_id)->assertHasNoErrors();
    $assigned = $component->viewData('students')->keyBy('id');
    expect((bool) $assigned[$recommended->user_id]->recommended_for_subject)->toBeTrue();
    expect($assignment->recommendedStudents()->count())->toBe(1);
});

it('marks and prevents assigning students already assigned to the same remedial subject', function () {
    $subject = Subject::factory()->create();
    $otherSubject = Subject::factory()->create();
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create([
        'activity_id' => $activity->id,
        'subject_id' => $subject->id,
        'year' => null,
    ]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $otherActivity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create([
        'activity_id' => $otherActivity->id,
        'subject_id' => $subject->id,
        'year' => null,
    ]);
    $otherRepetition = ActivityRepetition::factory()->create(['activity_id' => $otherActivity->id]);
    $assignedStudent = StudentProfile::factory()->create();
    $otherRepetition->students()->attach($assignedStudent->user_id);
    $differentSubjectActivity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create([
        'activity_id' => $differentSubjectActivity->id,
        'subject_id' => $otherSubject->id,
        'year' => null,
    ]);
    $differentSubjectRepetition = ActivityRepetition::factory()->create(['activity_id' => $differentSubjectActivity->id]);
    $differentSubjectStudent = StudentProfile::factory()->create(['school_class_id' => $assignedStudent->school_class_id]);
    $differentSubjectRepetition->students()->attach($differentSubjectStudent->user_id);
    $teacher = TeacherProfile::factory()->create();
    $assignment = $teacher->teachingAssignments()->create([
        'school_class_id' => $assignedStudent->school_class_id,
        'subject_id' => $subject->id,
    ]);
    $assignment->recommendedStudents()->attach($assignedStudent->id);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL,
        'activity' => $activity,
        'repetition' => $repetition,
    ])->assertSet('selectedShow', 'recommended')
        ->assertSee('Assegnato')
        ->assertSee('Segnalato');
    expect($component->viewData('candidates')->pluck('id')->all())->toBe([$assignedStudent->user_id]);

    $component->set('selectedShow', 'all');
    $candidates = $component->viewData('candidates')->keyBy('id');
    expect((bool) $candidates[$assignedStudent->user_id]->assigned_for_subject)->toBeTrue()
        ->and((bool) $candidates[$assignedStudent->user_id]->recommended_for_subject)->toBeTrue()
        ->and((bool) $candidates[$differentSubjectStudent->user_id]->assigned_for_subject)->toBeFalse();

    $disabledCheckboxPattern = '/<ui-checkbox\b(?=[^>]*\bvalue="'.preg_quote((string) $assignedStudent->user_id, '/').'")(?=[^>]*\bdisabled(?:\s|=|>))[^>]*>/';
    expect($component->html())->toMatch($disabledCheckboxPattern);

    $component->call('selectAllFilteredCandidates');
    expect($component->get('selectedCandidateIds'))->toBe([$differentSubjectStudent->user_id]);

    $component->set('selectedCandidateIds', [$assignedStudent->user_id])
        ->call('addSelectedStudents')
        ->assertHasErrors('selectedCandidateIds')
        ->call('addStudent', $assignedStudent->user_id)
        ->assertHasErrors('student')
        ->assertSee('Lo studente è già assegnato a una ripetizione di rinforzo per questa materia.');
    expect($repetition->students()->exists())->toBeFalse();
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
    $component->assertSee('rel="next"', false)->assertDontSee('Go to page', false)
        ->call('nextPage', 'candidatesPage');
    expect($component->viewData('candidates')->currentPage())->toBe(2);
    $component->set('search', 'Rossi Carla');
    expect($component->viewData('candidates')->pluck('id')->all())->toBe([$target->user_id]);
    $component->set('search', 'Classe unica');
    expect($component->viewData('candidates')->pluck('id')->all())->toBe([$target->user_id]);
    $component->assertSee('Per evidenziare le segnalazioni, specifica la materia');
});

it('filters candidates by beneficiary, year, track and class and assigns all matching students', function () {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $biennioClass = SchoolClass::factory()->create([
        'description' => '1A',
        'year' => 1,
        'section' => 'A',
        'track' => Track::ECONOMICO,
    ]);
    $triennioClass = SchoolClass::factory()->create([
        'description' => '3A',
        'year' => 3,
        'section' => 'A',
        'track' => Track::INFORMATICA,
    ]);
    StudentProfile::factory()->count(17)->create(['school_class_id' => $biennioClass->id]);
    $otherStudent = StudentProfile::factory()->create(['school_class_id' => $triennioClass->id]);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL,
        'activity' => $activity,
        'repetition' => $repetition,
    ])->set('selectedTrackGroup', TrackGroup::BIENNIO->value)
        ->set('selectedYear', '1')
        ->set('selectedTrack', Track::ECONOMICO->value)
        ->set('selectedClassId', (string) $biennioClass->id);

    expect($component->viewData('candidates')->total())->toBe(17);

    $component->call('selectAllFilteredCandidates');
    expect(count($component->get('selectedCandidateIds')))->toBe(17);

    $component->call('addSelectedStudents')->assertHasNoErrors();
    expect($repetition->students()->count())->toBe(17);
    expect($repetition->students()->wherePivot('origin', EnrollmentOrigin::STAFF->value)->count())->toBe(17);
    $this->assertDatabaseMissing('activity_repetition_student', [
        'activity_repetition_id' => $repetition->id,
        'user_id' => $otherStudent->user_id,
    ]);

    $component->set('selectedTrackGroup', TrackGroup::TRIENNIO->value)
        ->set('selectedTrack', '')
        ->set('selectedClassId', '');
    expect($component->viewData('candidates')->pluck('id')->all())->toBe([$otherStudent->user_id]);
});

it('preselects the remedial activity year and filters candidates accordingly', function (?int $activityYear, string $expectedYear, int $expectedCandidates) {
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create(['activity_id' => $activity->id, 'subject_id' => null, 'year' => $activityYear]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $matchingClass = SchoolClass::factory()->create(['year' => 2]);
    $otherClass = SchoolClass::factory()->create(['year' => 3]);
    StudentProfile::factory()->create(['school_class_id' => $matchingClass->id]);
    StudentProfile::factory()->create(['school_class_id' => $otherClass->id]);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL,
        'activity' => $activity,
        'repetition' => $repetition,
    ])->assertSet('selectedYear', $expectedYear)
        ->assertSet('selectedShow', 'all')
        ->set('selectedShow', 'recommended')
        ->assertSet('selectedShow', 'all');

    expect($component->viewData('candidates')->total())->toBe($expectedCandidates);
})->with([
    'anno impostato' => [2, '2', 1],
    'anno non impostato' => [null, '', 2],
]);

it('preselects the activity track for every activity type and filters candidates accordingly', function (ActivityType $activityType, ?Track $activityTrack, string $expectedTrack, int $expectedCandidates) {
    $activity = Activity::factory()->create([
        'activity_type' => $activityType,
        'track' => $activityTrack,
    ]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $matchingClass = SchoolClass::factory()->create(['track' => Track::ECONOMICO]);
    $otherClass = SchoolClass::factory()->create(['track' => Track::INFORMATICA]);
    StudentProfile::factory()->create(['school_class_id' => $matchingClass->id]);
    StudentProfile::factory()->create(['school_class_id' => $otherClass->id]);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => $activityType,
        'activity' => $activity,
        'repetition' => $repetition,
    ])->assertSet('selectedTrack', $expectedTrack)
        ->assertSet('selectedShow', 'all');

    expect($component->viewData('candidates')->total())->toBe($expectedCandidates);
})->with([
    'rinforzo con indirizzo' => [ActivityType::REMEDIAL, Track::ECONOMICO, Track::ECONOMICO->value, 1],
    'potenziamento con indirizzo' => [ActivityType::ENRICHMENT, Track::ECONOMICO, Track::ECONOMICO->value, 1],
    'rinforzo senza indirizzo' => [ActivityType::REMEDIAL, null, '', 2],
    'potenziamento senza indirizzo' => [ActivityType::ENRICHMENT, null, '', 2],
]);

it('matches the full track family when filtering candidates', function (Track $activityTrack, array $matchingTracks) {
    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track' => $activityTrack,
    ]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $studentIdsByTrack = [];

    foreach (Track::cases() as $schoolClassTrack) {
        $schoolClass = SchoolClass::factory()->create(['track' => $schoolClassTrack]);
        $studentIdsByTrack[$schoolClassTrack->value] = StudentProfile::factory()->create([
            'school_class_id' => $schoolClass->id,
        ])->user_id;
    }

    $expectedStudentIds = collect($matchingTracks)
        ->map(fn (Track $track) => $studentIdsByTrack[$track->value])
        ->sort()
        ->values()
        ->all();

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL,
        'activity' => $activity,
        'repetition' => $repetition,
    ]);

    expect($component->viewData('candidates')->pluck('id')->sort()->values()->all())->toBe($expectedStudentIds);
})->with([
    'economico include i suoi indirizzi' => [
        Track::ECONOMICO,
        [Track::ECONOMICO, Track::AFM, Track::RIM, Track::TURISTICO],
    ],
    'tecnologico include i suoi indirizzi' => [
        Track::TECNOLOGICO,
        [Track::TECNOLOGICO, Track::INFORMATICA, Track::GRAFICA, Track::ELETTRONICA, Track::MECCATRONICA],
    ],
    'un indirizzo specifico resta circoscritto' => [Track::AFM, [Track::AFM]],
]);

it('preselects the activity beneficiary and filters candidates accordingly', function (?TrackGroup $activityTrackGroup, string $expectedTrackGroup, int $matchingYear, int $otherYear, int $expectedCandidates) {
    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => $activityTrackGroup,
    ]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $matchingClass = SchoolClass::factory()->create([
        'description' => "{$matchingYear}A",
        'year' => $matchingYear,
        'section' => 'A',
    ]);
    $otherClass = SchoolClass::factory()->create([
        'description' => "{$otherYear}A",
        'year' => $otherYear,
        'section' => 'A',
    ]);
    StudentProfile::factory()->create(['school_class_id' => $matchingClass->id]);
    StudentProfile::factory()->create(['school_class_id' => $otherClass->id]);

    $component = Livewire::actingAs($this->admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::REMEDIAL,
        'activity' => $activity,
        'repetition' => $repetition,
    ])->assertSet('selectedTrackGroup', $expectedTrackGroup);

    expect($component->viewData('candidates')->total())->toBe($expectedCandidates);
})->with([
    'biennio' => [TrackGroup::BIENNIO, TrackGroup::BIENNIO->value, 1, 3, 1],
    'triennio' => [TrackGroup::TRIENNIO, TrackGroup::TRIENNIO->value, 4, 1, 1],
    'tutti' => [TrackGroup::TUTTI, TrackGroup::TUTTI->value, 1, 4, 2],
    'non specificato' => [null, TrackGroup::TUTTI->value, 1, 4, 2],
]);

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
    $component->set('selectedCandidateIds', [$teacher->id])
        ->call('addSelectedStudents')
        ->assertHasErrors('selectedCandidateIds');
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
