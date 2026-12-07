<?php

use App\Enums\ActivityType;
use App\Enums\Track;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\ScheduleSlot;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

it('shows course selection only in free slots and restores it when an enrichment is cancelled', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $remedialSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $firstSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $secondSlot = ScheduleSlot::factory()->create(['day_of_week' => 3, 'slot_number' => 1]);
    $freeSlot = ScheduleSlot::factory()->create(['day_of_week' => 4, 'slot_number' => 1]);
    $remedial = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL])->id]);
    $enrichment = ActivityRepetition::factory()->create();
    $remedial->students()->attach($student);
    $enrichment->students()->attach($student);
    foreach ([[$remedial, $remedialSlot], [$enrichment, $firstSlot], [$enrichment, $secondSlot]] as [$repetition, $slot]) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    }

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->assertDontSee('wire:click="openCourseSelection('.$remedialSlot->id.')"', false)
        ->assertDontSee('wire:click="openCourseSelection('.$firstSlot->id.')"', false)
        ->assertDontSee('wire:click="openCourseSelection('.$secondSlot->id.')"', false)
        ->assertSee('wire:click="openCourseSelection('.$freeSlot->id.')"', false)
        ->call('unenroll', $enrichment->id)
        ->assertHasNoErrors()
        ->assertSee('wire:click="openCourseSelection('.$firstSlot->id.')"', false)
        ->assertSee('wire:click="openCourseSelection('.$secondSlot->id.')"', false)
        ->assertDontSee('wire:click="openCourseSelection('.$remedialSlot->id.')"', false);
});

it('shows only assigned courses on the timetable and opens the selected slot choices in a modal', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $wednesday = ScheduleSlot::factory()->create(['day_of_week' => 3, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $remedial = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL, 'title' => 'Rinforzo assegnato'])->id]);
    $enrolled = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Potenziamento assegnato'])->id]);
    $available = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Corso disponibile'])->id]);
    $other = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Corso altro giorno'])->id]);
    $remedial->students()->attach($student);
    $enrolled->students()->attach($student);
    foreach ([[$remedial, $monday], [$enrolled, $tuesday], [$available, $wednesday], [$other, $monday]] as [$repetition, $slot]) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    }

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->assertSee('Rinforzo assegnato')->assertSee('Potenziamento assegnato')
        ->assertSee('Annulla iscrizione')->assertDontSee('Corso disponibile')->assertDontSee('Corso altro giorno')
        ->call('openCourseSelection', $monday->id)
        ->assertSee('Corso altro giorno')->assertSee('In sovrapposizione con')
        ->assertDontSee('Corso disponibile')
        ->call('openCourseSelection', $wednesday->id)
        ->assertSet('showCourseSelection', true)
        ->assertSee('Corso disponibile')->assertDontSee('Corso altro giorno')
        ->call('enroll', $available->id)
        ->assertHasNoErrors()->assertSet('showCourseSelection', false)->assertSee('Corso disponibile');

    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $available->id]);
    $page->call('unenroll', $remedial->id)->assertForbidden();
});

it('explains when a slot has no courses to choose and clears stale errors when opening the modal', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $unscheduled = ActivityRepetition::factory()->create();

    Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('enroll', $unscheduled->id)->assertHasErrors('selection')
        ->call('openCourseSelection', $slot->id)->assertHasNoErrors()
        ->assertSet('showCourseSelection', true)->assertSee('Nessun corso disponibile per questo slot.');
});

it('gates the page, menu and stale actions through the admin publication setting', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $settings = app(SettingsService::class);

    $this->get(route('student.course-selection'))->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('student.course-selection'))->assertForbidden();
    $this->get(route('dashboard'))->assertDontSee(route('student.course-selection'));
    Livewire::actingAs($admin)->test('pages::settings.admin.publication')
        ->call('toggle', SettingsService::COURSE_SELECTION_PUBLISHED)->assertHasNoErrors();
    $this->actingAs($teacher)->get(route('student.course-selection'))->assertForbidden();
    $this->actingAs($student)->get(route('dashboard'))->assertSee(route('student.course-selection'));
    $this->get(route('student.course-selection'))->assertSee('Scelta corsi');
    $page = Livewire::actingAs($student)->test('pages::student.course-selection');

    $settings->set(SettingsService::COURSE_SELECTION_PUBLISHED, false);
    $page->call('enroll', 123)->assertForbidden();
    $this->actingAs($student)->get(route('dashboard'))->assertDontSee(route('student.course-selection'));
});

it('enrolls and cancels entire repetitions and permits other repetitions of the same activity', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $profile = StudentProfile::factory()->create();
    $profile->user->assignRole('student');
    $activity = Activity::factory()->create(['title' => 'Musica']);
    $first = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'max_students' => 1]);
    $second = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $wednesday = ScheduleSlot::factory()->create(['day_of_week' => 3, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $first->id, 'schedule_slot_id' => $monday->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $first->id, 'schedule_slot_id' => $tuesday->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $second->id, 'schedule_slot_id' => $wednesday->id]);

    $page = Livewire::actingAs($profile->user)->test('pages::student.course-selection')
        ->assertSee('Lunedì')->assertSee('Martedì')
        ->call('openCourseSelection', $monday->id)->assertSee('Musica')->assertSee('Comprende:')
        ->call('enroll', $first->id)->assertHasNoErrors()->assertSee('Annulla iscrizione')
        ->call('enroll', $second->id)->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $first->id]);
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $second->id]);

    $page->call('unenroll', $first->id)->assertHasNoErrors();
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $first->id]);
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $second->id]);
});

it('rejects full courses and conflicts with any slot of an assigned remedial activity', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $profile = StudentProfile::factory()->create();
    $profile->user->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $otherSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $remedial = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL, 'title' => 'Rinforzo matematica'])->id]);
    $remedial->students()->attach($profile->user_id);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $remedial->id, 'schedule_slot_id' => $slot->id]);
    $conflicting = ActivityRepetition::factory()->create();
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $conflicting->id, 'schedule_slot_id' => $otherSlot->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $conflicting->id, 'schedule_slot_id' => $slot->id]);
    $full = ActivityRepetition::factory()->create(['max_students' => 1]);
    $full->students()->attach(User::factory()->create());
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $full->id, 'schedule_slot_id' => $otherSlot->id]);

    $page = Livewire::actingAs($profile->user)->test('pages::student.course-selection')
        ->assertSee('Rinforzo matematica')->call('openCourseSelection', $otherSlot->id)->assertSee('Corso pieno')
        ->call('enroll', $full->id)->assertHasErrors('selection')->assertSee('Il corso è già pieno.')
        ->call('enroll', $conflicting->id)->assertHasErrors('selection')->assertSee('Il corso si sovrappone')
        ->call('unenroll', $remedial->id)->assertForbidden();
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $full->id]);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $conflicting->id]);
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $remedial->id]);
});

it('rechecks the last seat when a student acts on a stale page', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $first = User::factory()->create();
    $first->assignRole('student');
    $second = User::factory()->create();
    $second->assignRole('student');
    $repetition = ActivityRepetition::factory()->create(['max_students' => 1]);
    $slot = ScheduleSlot::factory()->create();
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    $stalePage = Livewire::actingAs($second)->test('pages::student.course-selection')->call('openCourseSelection', $slot->id)->assertSee('Scegli');

    Livewire::actingAs($first)->test('pages::student.course-selection')->call('enroll', $repetition->id)->assertHasNoErrors();
    Livewire::actingAs($second);
    $stalePage->call('enroll', $repetition->id)->assertHasErrors('selection')->assertSee('Il corso è già pieno.');
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $first->id, 'activity_repetition_id' => $repetition->id]);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $second->id, 'activity_repetition_id' => $repetition->id]);
});

it('detects overlapping times even when they are different slots and rejects courses with unknown student eligibility', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $firstSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:30:00']);
    $overlappingSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 2, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    $assigned = ActivityRepetition::factory()->create();
    $assigned->students()->attach($student);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $assigned->id, 'schedule_slot_id' => $firstSlot->id]);
    $overlapping = ActivityRepetition::factory()->create();
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $overlapping->id, 'schedule_slot_id' => $overlappingSlot->id]);
    $restricted = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['track_group' => TrackGroup::TRIENNIO])->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $restricted->id, 'schedule_slot_id' => $overlappingSlot->id]);

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('enroll', $overlapping->id)->assertHasErrors('selection')->assertSee('Il corso si sovrappone')
        ->call('enroll', $restricted->id)->assertHasErrors('selection')->assertSee('Questo corso non è disponibile');
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $overlapping->id]);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $restricted->id]);
});

it('only offers compatible scheduled enrichment courses and validates manipulated selections', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $class = SchoolClass::factory()->create(['year' => 3, 'track' => Track::INFORMATICA]);
    $profile = StudentProfile::factory()->create(['school_class_id' => $class->id]);
    $profile->user->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $compatible = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Compatibile', 'track' => Track::TECNOLOGICO, 'track_group' => TrackGroup::TRIENNIO])->id]);
    $wrongGroup = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Biennio', 'track_group' => TrackGroup::BIENNIO])->id]);
    $wrongTrack = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Economico', 'track' => Track::ECONOMICO])->id]);
    $unscheduled = ActivityRepetition::factory()->create();
    foreach ([$compatible, $wrongGroup, $wrongTrack] as $repetition) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    }

    $page = Livewire::actingAs($profile->user)->test('pages::student.course-selection')
        ->call('openCourseSelection', $slot->id)
        ->assertSee('Compatibile')->assertDontSee('Biennio')->assertDontSee('Economico');
    foreach ([$wrongGroup, $wrongTrack, $unscheduled] as $repetition) {
        $page->call('enroll', $repetition->id)->assertHasErrors('selection');
        $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $repetition->id]);
    }
    $page->call('enroll', $compatible->id)->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $compatible->id]);
});
