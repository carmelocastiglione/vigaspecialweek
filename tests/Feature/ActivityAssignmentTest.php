<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

it('allows a student to request and cancel an assignment without reserving a course', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $third = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 3]);

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $slot->id)
        ->assertSee('Assegnami a un corso scelto dallo staff')
        ->call('requestAssignment')->assertHasNoErrors()->assertSee('In attesa di assegnazione')
        ->assertSeeHtml('bg-sky-50')
        ->assertDontSee('wire:click="openCourseSelection('.$slot->id.')"', false)
        ->call('openCourseSelection', $slot->id)->assertHasErrors('selection');
    expect(DB::table('activity_assignment_requests')->count())->toBe(1);
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);
    $page->call('cancelAssignmentRequest', $slot->id)->assertDontSee('In attesa di assegnazione')
        ->assertSee('wire:click="openCourseSelection('.$slot->id.')"', false);
    $this->assertDatabaseMissing('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);
    $page->call('openCourseSelection', $third->id)->call('requestAssignment')->assertHasErrors('selection');
    $this->assertDatabaseMissing('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $third->id]);
});

it('prevents students from selecting courses that overlap a pending request until it is cancelled', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $first = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $second = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $repetition = ActivityRepetition::factory()->create();
    DB::table('activity_assignment_requests')->insert(['user_id' => $student->id, 'schedule_slot_id' => $second->id]);
    foreach ([$first, $second] as $slot) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    }

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $first->id)
        ->assertSee('Annulla la richiesta di assegnazione prima di scegliere questo corso.')
        ->assertDontSee('wire:click="enroll('.$repetition->id.')"', false)
        ->call('enroll', $repetition->id)->assertHasErrors('selection');
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $repetition->id]);
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $second->id]);

    $page->call('cancelAssignmentRequest', $second->id)
        ->call('openCourseSelection', $first->id)
        ->assertSee('wire:click="enroll('.$repetition->id.')"', false)
        ->call('enroll', $repetition->id)->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $repetition->id, 'origin' => EnrollmentOrigin::STUDENT->value]);
});

it('rejects a stale course choice when a request is made for an overlapping slot', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $courseSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '10:00:00']);
    $requestedSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 2, 'start_time' => '09:00:00', 'end_time' => '11:00:00']);
    $repetition = ActivityRepetition::factory()->create();
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $courseSlot->id]);

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $courseSlot->id)
        ->assertSee('wire:click="enroll('.$repetition->id.')"', false);
    DB::table('activity_assignment_requests')->insert(['user_id' => $student->id, 'schedule_slot_id' => $requestedSlot->id]);

    $page->call('enroll', $repetition->id)->assertHasErrors('selection')
        ->assertSee('Annulla la richiesta di assegnazione prima di scegliere questo corso.')
        ->assertDontSee('wire:click="enroll('.$repetition->id.')"', false);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $repetition->id]);
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $requestedSlot->id]);
});

it('retains a request when staff assigns a course through the existing page', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    DB::table('activity_assignment_requests')->insert(['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);

    Livewire::actingAs($admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
    ])->call('addStudent', $student->id)->assertHasNoErrors();
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);
});

it('retains a request when an already assigned activity is scheduled', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    $repetition->students()->attach($student);
    DB::table('activity_assignment_requests')->insert(['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);

    $schedule = Livewire::actingAs($admin)->test('pages::activities.repetition-schedule', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
    ])->set('scheduleSlotId', $slot->id)->call('save')->assertHasNoErrors();
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);
    $adminPage = Livewire::actingAs($admin)->test('pages::admin.activity-assignments');
    expect($adminPage->viewData('requested')->total())->toBe(0);

    $schedule->call('delete', $repetition->repetitionSlots()->firstOrFail()->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('requested')->total())->toBe(1);
});

it('refuses requests for slots overlapping an assigned activity', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '10:00:00']);
    $other = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 2, 'start_time' => '09:00:00', 'end_time' => '11:00:00']);
    $assigned = ActivityRepetition::factory()->create();
    $assigned->students()->attach($student);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $assigned->id, 'schedule_slot_id' => $other->id]);

    Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $slot->id)->call('requestAssignment')->assertHasErrors('selection');
    $this->assertDatabaseMissing('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);
});

it('lets admins assign full courses and retains requests even when selection is closed', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create(['name' => 'Ada', 'surname' => 'Rossi']);
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $full = ActivityRepetition::factory()->create(['max_students' => 1, 'activity_id' => Activity::factory()->create(['title' => 'Corso completo'])->id]);
    $full->students()->attach(User::factory()->create());
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $full->id, 'schedule_slot_id' => $slot->id]);
    DB::table('activity_assignment_requests')->insert(['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);

    $this->actingAs($admin)->get(route('dashboard'))->assertSeeInOrder(['Dati utente', 'Segnalazioni rinforzo', 'Assegnazione studenti']);
    Livewire::actingAs($admin)->test('pages::admin.activity-assignments')
        ->assertSee('Rossi Ada')->assertSee('Richieste di assegnazione')->assertSee('Slot senza attività')
        ->call('openAssignment', $student->id, $slot->id)->assertSee('Corso completo')->assertSee('1 / 1 posti')
        ->call('assign', $full->id)->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $full->id, 'origin' => EnrollmentOrigin::STAFF->value]);
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);
});

it('restores a fulfilled request when the staff assignment is removed', function () {
    $settings = app(SettingsService::class);
    $settings->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $settings->set(SettingsService::STUDENT_SCHEDULE_PUBLISHED, true);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create(['name' => 'Ada', 'surname' => 'Rossi']);
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    DB::table('activity_assignment_requests')->insert(['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);

    $adminPage = Livewire::actingAs($admin)->test('pages::admin.activity-assignments');
    expect($adminPage->viewData('requested')->total())->toBe(1);
    $adminPage->call('openAssignment', $student->id, $slot->id)->call('assign', $repetition->id)->assertHasNoErrors();
    expect($adminPage->viewData('requested')->total())->toBe(0);
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);

    Livewire::actingAs($student)->test('pages::student.course-selection')
        ->assertDontSee('In attesa di assegnazione')
        ->call('cancelAssignmentRequest', $slot->id)->assertHasErrors('selection');
    Livewire::actingAs($student)->test('pages::student.schedule')->assertDontSee('In attesa di assegnazione');
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);

    Livewire::actingAs($admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
    ])->call('removeStudent', $student->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('requested')->total())->toBe(1);
    Livewire::actingAs($student)->test('pages::student.course-selection')->assertSee('In attesa di assegnazione');
    Livewire::actingAs($student)->test('pages::student.schedule')->assertSee('In attesa di assegnazione');

    $this->actingAs($admin);
    $adminPage->call('openAssignment', $student->id, $slot->id)->call('assign', $repetition->id)->assertHasNoErrors();
    expect($adminPage->viewData('requested')->total())->toBe(0);
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);
});

it('keeps requests fulfilled while any assigned activity overlaps and isolates other slots and students', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $otherStudent = User::factory()->create();
    $otherStudent->assignRole('student');
    $requested = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '10:00:00']);
    $overlap = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 2, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    $adjacent = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 4, 'start_time' => '10:00:00', 'end_time' => '11:00:00']);
    $first = ActivityRepetition::factory()->create();
    $second = ActivityRepetition::factory()->create();
    foreach ([$first, $second] as $repetition) {
        $repetition->students()->attach($student, ['origin' => EnrollmentOrigin::STAFF->value]);
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $overlap->id]);
    }
    DB::table('activity_assignment_requests')->insert([
        ['user_id' => $student->id, 'schedule_slot_id' => $requested->id],
        ['user_id' => $student->id, 'schedule_slot_id' => $adjacent->id],
        ['user_id' => $otherStudent->id, 'schedule_slot_id' => $requested->id],
    ]);

    $adminPage = Livewire::actingAs($admin)->test('pages::admin.activity-assignments');
    expect($adminPage->viewData('requested')->total())->toBe(2);
    Livewire::actingAs($admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $first->activity, 'repetition' => $first,
    ])->call('removeStudent', $student->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('requested')->total())->toBe(2);
    Livewire::actingAs($admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $second->activity, 'repetition' => $second,
    ])->call('removeStudent', $student->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('requested')->total())->toBe(3);
});

it('rejects incompatible and overlapping admin assignments and prevents student access', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $other = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $assigned = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL])->id]);
    $assigned->students()->attach($student);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $assigned->id, 'schedule_slot_id' => $other->id]);
    $conflicting = ActivityRepetition::factory()->create();
    $incompatible = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['track_group' => TrackGroup::TRIENNIO])->id]);
    foreach ([[$conflicting, $slot], [$conflicting, $other], [$incompatible, $slot]] as [$repetition, $courseSlot]) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $courseSlot->id]);
    }
    $this->actingAs($student)->get(route('admin.activity-assignments'))->assertForbidden();

    Livewire::actingAs($admin)->test('pages::admin.activity-assignments')
        ->call('openAssignment', $student->id, $slot->id)
        ->call('assign', $conflicting->id)->assertHasErrors('selection')
        ->call('assign', $incompatible->id)->assertHasErrors('selection');
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $conflicting->id]);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $incompatible->id]);
});
