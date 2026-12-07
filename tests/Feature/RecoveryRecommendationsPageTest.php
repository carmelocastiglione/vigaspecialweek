<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\RemedialActivity;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeachingAssignment;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function recoveryAdmin(): User
{
    Role::findOrCreate('admin');
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

function pageRecoveryAssignment(): TeachingAssignment
{
    return TeachingAssignment::forceCreate([
        'teacher_profile_id' => TeacherProfile::factory()->create()->id,
        'school_class_id' => SchoolClass::factory()->create()->id,
        'subject_id' => Subject::factory()->create()->id,
    ]);
}

it('shows recovery recommendations page to admin', function () {
    $this->actingAs(recoveryAdmin())->get(route('admin.recovery-recommendations'))
        ->assertOk()->assertSee('Segnalazioni rinforzo');
});

it('filters the recommendations list by teacher name, surname or email ignoring case', function (string $search) {
    $match = pageRecoveryAssignment();
    $match->teacherProfile->user->update(['name' => 'Mario', 'surname' => 'Rossi', 'email' => 'mario.rossi@example.test']);
    $other = pageRecoveryAssignment();
    $other->teacherProfile->user->update(['name' => 'Luca', 'surname' => 'Bianchi', 'email' => 'luca@example.test']);

    $this->actingAs(recoveryAdmin());
    Livewire::test('pages::recovery-recommendations.index')
        ->assertSee('Bianchi Luca')
        ->set('search', $search)
        ->assertSee('Rossi Mario')
        ->assertDontSee('Bianchi Luca');
})->with(['MARIO', 'rOSSi', 'MARIO.ROSSI@EXAMPLE']);

it('counts distinct recommended students assigned to remedial repetitions by subject and class', function () {
    $schoolClass = SchoolClass::factory()->create();
    $otherClass = SchoolClass::factory()->create();
    $subject = Subject::factory()->create();
    $otherSubject = Subject::factory()->create();
    $assignment = pageRecoveryAssignment();
    $assignment->update(['school_class_id' => $schoolClass->id, 'subject_id' => $subject->id]);
    $otherAssignment = pageRecoveryAssignment();
    $otherAssignment->update(['school_class_id' => $otherClass->id, 'subject_id' => $subject->id]);
    $otherSubjectAssignment = pageRecoveryAssignment();
    $otherSubjectAssignment->update(['school_class_id' => $schoolClass->id, 'subject_id' => $otherSubject->id]);

    $firstStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $secondStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $unrecommendedStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $otherClassStudent = StudentProfile::factory()->create(['school_class_id' => $otherClass->id]);
    $otherClassUnassignedStudent = StudentProfile::factory()->create(['school_class_id' => $otherClass->id]);
    $otherSubjectStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $assignment->recommendedStudents()->attach([$firstStudent->id, $secondStudent->id]);
    $otherAssignment->recommendedStudents()->attach([$otherClassStudent->id, $otherClassUnassignedStudent->id]);
    $otherSubjectAssignment->recommendedStudents()->attach($otherSubjectStudent->id);

    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create([
        'activity_id' => $activity->id,
        'subject_id' => $subject->id,
    ]);
    $firstRepetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $secondRepetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $firstRepetition->students()->attach([
        $firstStudent->user_id,
        $secondStudent->user_id,
        $unrecommendedStudent->user_id,
        $otherClassStudent->user_id,
    ]);
    $secondRepetition->students()->attach($firstStudent->user_id);

    $otherSubjectActivity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create([
        'activity_id' => $otherSubjectActivity->id,
        'subject_id' => $otherSubject->id,
    ]);
    $otherSubjectRepetition = ActivityRepetition::factory()->create(['activity_id' => $otherSubjectActivity->id]);
    $otherSubjectRepetition->students()->attach($otherSubjectStudent->user_id);

    $this->actingAs(recoveryAdmin());
    Livewire::test('pages::recovery-recommendations.index')
        ->assertSeeInOrder(['Segnalazioni', 'Assegnazioni', 'Azioni'])
        ->assertSeeHtml('bg-green-400/20')
        ->assertSeeHtml('bg-red-400/20')
        ->assertViewHas('assignments', fn ($assignments) => $assignments->firstWhere('id', $assignment->id)->assigned_students_count === 2
            && $assignments->firstWhere('id', $otherAssignment->id)->recommended_students_count === 2
            && $assignments->firstWhere('id', $otherAssignment->id)->assigned_students_count === 1
            && $assignments->firstWhere('id', $otherSubjectAssignment->id)->assigned_students_count === 1);
});

it('counts available repetitions for each subject and class year', function () {
    $schoolClass = SchoolClass::factory()->create(['year' => 3]);
    $otherClass = SchoolClass::factory()->create(['year' => 2]);
    $subject = Subject::factory()->create();
    $otherSubject = Subject::factory()->create();
    $assignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $subject->id,
    ]);
    $otherYearAssignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $otherClass->id,
        'subject_id' => $subject->id,
    ]);

    $compatibleActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $compatibleActivity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    ActivityRepetition::factory()->count(2)->create(['activity_id' => $compatibleActivity->id]);

    $allYearsActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TUTTI,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $allYearsActivity->id,
        'subject_id' => $subject->id,
        'year' => null,
    ]);
    ActivityRepetition::factory()->create(['activity_id' => $allYearsActivity->id]);

    $wrongYearActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $wrongYearActivity->id,
        'subject_id' => $subject->id,
        'year' => 4,
    ]);
    ActivityRepetition::factory()->create(['activity_id' => $wrongYearActivity->id]);

    $wrongTrackGroupActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::BIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $wrongTrackGroupActivity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    ActivityRepetition::factory()->create(['activity_id' => $wrongTrackGroupActivity->id]);

    $wrongSubjectActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $wrongSubjectActivity->id,
        'subject_id' => $otherSubject->id,
        'year' => 3,
    ]);
    ActivityRepetition::factory()->create(['activity_id' => $wrongSubjectActivity->id]);

    Livewire::actingAs(recoveryAdmin())->test('pages::recovery-recommendations.index')
        ->assertSeeInOrder(['Segnalazioni', 'Corsi disp.', 'Assegnazioni'])
        ->assertViewHas('assignments', fn ($assignments) => $assignments->firstWhere('id', $assignment->id)->available_repetitions_count === 3
            && $assignments->firstWhere('id', $otherYearAssignment->id)->available_repetitions_count === 1);
});

it('adds and removes students of the assignment class', function () {
    $assignment = pageRecoveryAssignment();
    $student = StudentProfile::factory()->create(['school_class_id' => $assignment->school_class_id]);

    $this->actingAs(recoveryAdmin());
    Livewire::test('pages::recovery-recommendations.show', ['assignment' => $assignment->id])
        ->set('studentProfileToAdd', $student->id)
        ->call('addStudent')
        ->assertHasNoErrors();
    expect($assignment->recommendedStudents()->count())->toBe(1);

    Livewire::test('pages::recovery-recommendations.show', ['assignment' => $assignment->id])
        ->call('removeStudent', $student->id);
    expect($assignment->recommendedStudents()->count())->toBe(0);
});

it('rejects students from other classes', function () {
    $assignment = pageRecoveryAssignment();
    $other = StudentProfile::factory()->create();

    $this->actingAs(recoveryAdmin());
    Livewire::test('pages::recovery-recommendations.show', ['assignment' => $assignment->id])
        ->set('studentProfileToAdd', $other->id)
        ->call('addStudent')
        ->assertHasErrors('studentProfileToAdd');
    expect($assignment->recommendedStudents()->count())->toBe(0);
});

it('assigns a recommended student to a compatible repetition from the recommendation page', function () {
    $admin = recoveryAdmin();
    $schoolClass = SchoolClass::factory()->create(['year' => 3]);
    $subject = Subject::factory()->create();
    $assignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $subject->id,
    ]);
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $assignment->recommendedStudents()->attach($student->id);

    $teacher = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    $secondaryTeacher = User::factory()->create(['name' => 'Lucia', 'surname' => 'Bianchi']);
    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'title' => 'Rinforzo compatibile',
        'track_group' => TrackGroup::TRIENNIO,
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $activity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    $repetition = ActivityRepetition::factory()->create([
        'activity_id' => $activity->id,
        'name' => 'Gruppo A',
        'max_students' => 0,
    ]);

    $component = Livewire::actingAs($admin)->test('pages::recovery-recommendations.show', [
        'assignment' => $assignment->id,
    ])->assertSee('Non assegnato')
        ->assertSee('Assegna a un corso')
        ->assertSeeHtml('wire:key="assignment-action-'.$student->id.'-add"')
        ->call('openAssignmentModal', $student->id)
        ->assertSet('showAssignmentModal', true)
        ->assertSet('repetitionToAssign', $repetition->id)
        ->assertSee('Assegna a un corso')
        ->assertSee('Rinforzo compatibile')
        ->assertSee('Gruppo A')
        ->assertSee('Secondo docente: Bianchi Lucia')
        ->assertSee('Capienza raggiunta')
        ->call('assignStudentToRepetition')
        ->assertHasNoErrors()
        ->assertSet('showAssignmentModal', false)
        ->assertSee('Rimuovi assegnazione')
        ->assertSeeHtml('wire:key="assignment-action-'.$student->id.'-remove"')
        ->assertSeeHtml('wire:click="removeStudentFromRepetition('.$student->id.')"')
        ->assertDontSeeHtml('wire:click="openAssignmentModal('.$student->id.')"')
        ->assertSee('Assegnato: Rinforzo compatibile')
        ->assertSee('Gruppo A');

    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $repetition->id,
        'user_id' => $student->user_id,
        'origin' => EnrollmentOrigin::STAFF->value,
    ]);

    $component->call('removeStudentFromRepetition', $student->id)
        ->assertSee('Non assegnato')
        ->assertSee('Assegna a un corso')
        ->assertSeeHtml('wire:key="assignment-action-'.$student->id.'-add"')
        ->assertDontSeeHtml('wire:click="removeStudentFromRepetition('.$student->id.')"');

    $this->assertDatabaseMissing('activity_repetition_student', [
        'activity_repetition_id' => $repetition->id,
        'user_id' => $student->user_id,
    ]);
});

it('assigns selected unassigned students to the same compatible repetition', function () {
    $schoolClass = SchoolClass::factory()->create(['year' => 3]);
    $subject = Subject::factory()->create();
    $assignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $subject->id,
    ]);
    $firstStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $secondStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $alreadyAssignedStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $assignment->recommendedStudents()->attach([
        $firstStudent->id,
        $secondStudent->id,
        $alreadyAssignedStudent->id,
    ]);

    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'title' => 'Rinforzo compatibile',
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $activity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    $repetition = ActivityRepetition::factory()->create([
        'activity_id' => $activity->id,
        'name' => 'Gruppo A',
        'max_students' => 1,
    ]);
    $otherRepetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $otherRepetition->students()->attach($alreadyAssignedStudent->user_id);

    $component = Livewire::actingAs(recoveryAdmin())->test('pages::recovery-recommendations.show', [
        'assignment' => $assignment->id,
    ])->call('selectAllUnassignedStudents');

    $selectedStudentProfileIds = array_map('intval', $component->get('selectedStudentProfileIds'));
    sort($selectedStudentProfileIds);
    expect($selectedStudentProfileIds)->toBe([$firstStudent->id, $secondStudent->id]);

    $component->call('openBulkAssignmentModal')
        ->assertSet('showAssignmentModal', true)
        ->assertSee('2 studenti selezionati')
        ->assertSee($firstStudent->user->surname.' '.$firstStudent->user->name)
        ->assertSee($secondStudent->user->surname.' '.$secondStudent->user->name)
        ->assertSee('La selezione supera la capienza')
        ->set('repetitionToAssign', $repetition->id)
        ->call('assignStudentToRepetition')
        ->assertHasNoErrors()
        ->assertSet('showAssignmentModal', false)
        ->assertSet('selectedStudentProfileIds', [])
        ->assertSee('Rimuovi assegnazione');

    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $repetition->id,
        'user_id' => $firstStudent->user_id,
    ]);
    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $repetition->id,
        'user_id' => $secondStudent->user_id,
    ]);
    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $otherRepetition->id,
        'user_id' => $alreadyAssignedStudent->user_id,
    ]);
});

it('does not partially assign selected students if one is assigned while the modal is open', function () {
    $schoolClass = SchoolClass::factory()->create(['year' => 3]);
    $subject = Subject::factory()->create();
    $assignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $subject->id,
    ]);
    $firstStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $secondStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $assignment->recommendedStudents()->attach([$firstStudent->id, $secondStudent->id]);

    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $activity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    $targetRepetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $otherRepetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);

    $component = Livewire::actingAs(recoveryAdmin())->test('pages::recovery-recommendations.show', [
        'assignment' => $assignment->id,
    ])->set('selectedStudentProfileIds', [$firstStudent->id, $secondStudent->id])
        ->call('openBulkAssignmentModal')
        ->set('repetitionToAssign', $targetRepetition->id);

    $otherRepetition->students()->attach($firstStudent->user_id);

    $component->call('assignStudentToRepetition')
        ->assertHasErrors('repetitionToAssign');

    $this->assertDatabaseMissing('activity_repetition_student', [
        'activity_repetition_id' => $targetRepetition->id,
        'user_id' => $firstStudent->user_id,
    ]);
    $this->assertDatabaseMissing('activity_repetition_student', [
        'activity_repetition_id' => $targetRepetition->id,
        'user_id' => $secondStudent->user_id,
    ]);
    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $otherRepetition->id,
        'user_id' => $firstStudent->user_id,
    ]);
});

it('removes all compatible course assignments for recommended students only', function () {
    $schoolClass = SchoolClass::factory()->create(['year' => 3]);
    $subject = Subject::factory()->create();
    $otherSubject = Subject::factory()->create();
    $assignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $subject->id,
    ]);
    $firstStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $secondStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $unrecommendedStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $assignment->recommendedStudents()->attach([$firstStudent->id, $secondStudent->id]);

    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $activity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $repetition->students()->attach([$firstStudent->user_id, $unrecommendedStudent->user_id]);
    $secondRepetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $secondRepetition->students()->attach($firstStudent->user_id);

    $otherSubjectActivity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    RemedialActivity::factory()->create([
        'activity_id' => $otherSubjectActivity->id,
        'subject_id' => $otherSubject->id,
        'year' => 3,
    ]);
    $otherSubjectRepetition = ActivityRepetition::factory()->create(['activity_id' => $otherSubjectActivity->id]);
    $otherSubjectRepetition->students()->attach($secondStudent->user_id);

    Livewire::actingAs(recoveryAdmin())->test('pages::recovery-recommendations.show', [
        'assignment' => $assignment->id,
    ])->assertSee('Rimuovi tutti gli studenti già assegnati')
        ->call('removeAllAssignedStudents');

    $this->assertDatabaseMissing('activity_repetition_student', [
        'activity_repetition_id' => $repetition->id,
        'user_id' => $firstStudent->user_id,
    ]);
    $this->assertDatabaseMissing('activity_repetition_student', [
        'activity_repetition_id' => $secondRepetition->id,
        'user_id' => $firstStudent->user_id,
    ]);
    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $repetition->id,
        'user_id' => $unrecommendedStudent->user_id,
    ]);
    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $otherSubjectRepetition->id,
        'user_id' => $secondStudent->user_id,
    ]);
});

it('prevents assigning a recommended student to a second compatible repetition', function () {
    $schoolClass = SchoolClass::factory()->create(['year' => 3]);
    $subject = Subject::factory()->create();
    $assignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $subject->id,
    ]);
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $assignment->recommendedStudents()->attach($student->id);

    $activity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $activity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    $existingRepetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $secondRepetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $existingRepetition->students()->attach($student->user_id);

    $component = Livewire::actingAs(recoveryAdmin())->test('pages::recovery-recommendations.show', [
        'assignment' => $assignment->id,
    ])->assertSee('Rimuovi assegnazione')
        ->call('openAssignmentModal', $student->id)
        ->assertSet('repetitionToAssign', $secondRepetition->id)
        ->call('assignStudentToRepetition')
        ->assertHasErrors('repetitionToAssign')
        ->assertSee('Rimuovi assegnazione');

    expect($secondRepetition->students()->whereKey($student->user_id)->exists())->toBeFalse();
    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $existingRepetition->id,
        'user_id' => $student->user_id,
    ]);
});

it('rejects incompatible and duplicate quick assignments', function () {
    $admin = recoveryAdmin();
    $schoolClass = SchoolClass::factory()->create(['year' => 3]);
    $subject = Subject::factory()->create();
    $assignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $subject->id,
    ]);
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $assignment->recommendedStudents()->attach($student->id);

    $compatibleActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'title' => 'Rinforzo compatibile',
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $compatibleActivity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    $compatibleRepetition = ActivityRepetition::factory()->create(['activity_id' => $compatibleActivity->id]);

    $wrongSubjectActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'title' => 'Materia diversa',
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $wrongSubjectActivity->id,
        'subject_id' => Subject::factory()->create()->id,
        'year' => 3,
    ]);
    $wrongSubjectRepetition = ActivityRepetition::factory()->create(['activity_id' => $wrongSubjectActivity->id]);

    $wrongYearActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'title' => 'Anno diverso',
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $wrongYearActivity->id,
        'subject_id' => $subject->id,
        'year' => 4,
    ]);
    $wrongYearRepetition = ActivityRepetition::factory()->create(['activity_id' => $wrongYearActivity->id]);

    $wrongTrackGroupActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'title' => 'Indirizzo diverso',
        'track_group' => TrackGroup::BIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $wrongTrackGroupActivity->id,
        'subject_id' => $subject->id,
        'year' => 3,
    ]);
    $wrongTrackGroupRepetition = ActivityRepetition::factory()->create(['activity_id' => $wrongTrackGroupActivity->id]);

    $component = Livewire::actingAs($admin)->test('pages::recovery-recommendations.show', [
        'assignment' => $assignment->id,
    ])->call('openAssignmentModal', $student->id)
        ->assertSee('Rinforzo compatibile')
        ->assertDontSee('Materia diversa')
        ->assertDontSee('Anno diverso')
        ->assertDontSee('Indirizzo diverso')
        ->set('repetitionToAssign', $wrongSubjectRepetition->id)
        ->call('assignStudentToRepetition')
        ->assertHasErrors('repetitionToAssign');

    expect($wrongYearRepetition->students()->exists())->toBeFalse()
        ->and($wrongTrackGroupRepetition->students()->exists())->toBeFalse();

    $component->set('repetitionToAssign', $compatibleRepetition->id)
        ->call('assignStudentToRepetition')
        ->assertHasNoErrors()
        ->call('openAssignmentModal', $student->id)
        ->assertSee('Nessuna ripetizione di rinforzo compatibile')
        ->set('repetitionToAssign', $compatibleRepetition->id)
        ->call('assignStudentToRepetition')
        ->assertHasErrors('repetitionToAssign');

    $this->assertDatabaseHas('activity_repetition_student', [
        'activity_repetition_id' => $compatibleRepetition->id,
        'user_id' => $student->user_id,
    ]);
    $this->assertDatabaseMissing('activity_repetition_student', [
        'activity_repetition_id' => $wrongSubjectRepetition->id,
        'user_id' => $student->user_id,
    ]);
});
