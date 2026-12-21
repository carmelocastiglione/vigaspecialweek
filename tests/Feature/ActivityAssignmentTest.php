<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\ScheduleSlot;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\ActivityAssignmentService;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

it('reports a missing schedule slot while checking conflicts', function (bool $missingCandidate) {
    $candidate = ActivityRepetitionSlot::factory()->create();
    $existing = ActivityRepetitionSlot::factory()->create();
    $repetition = $candidate->activityRepetition;
    $assigned = $existing->activityRepetition;
    $repetition->setRelation('repetitionSlots', collect([$candidate]));
    $assigned->setRelation('repetitionSlots', collect([$existing]));
    $missing = $missingCandidate ? $candidate : $existing;
    $missing->setRelation('scheduleSlot', null);

    expect(fn () => app(ActivityAssignmentService::class)->conflictingSlots($repetition, collect([$assigned])))
        ->toThrow(LogicException::class, "Slot orario {$missing->schedule_slot_id} non disponibile.");
})->with([
    'candidate slot missing' => [true],
    'assigned slot missing' => [false],
]);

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
    expect($adminPage->viewData('statistics')->request_count)->toBe(0);

    $schedule->call('delete', $repetition->repetitionSlots()->firstOrFail()->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('statistics')->request_count)->toBe(1);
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

it('assigns a requested student to a full compatible enrichment course', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create(['name' => 'Ada', 'surname' => 'Rossi']);
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    ScheduleSlot::factory()->create(['day_of_week' => 3, 'slot_number' => 3]);
    $full = ActivityRepetition::factory()->create(['max_students' => 1, 'activity_id' => Activity::factory()->create(['title' => 'Corso completo'])->id]);
    $full->students()->attach(User::factory()->create());
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $full->id, 'schedule_slot_id' => $slot->id]);
    DB::table('activity_assignment_requests')->insert(['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);

    $this->actingAs($admin)->get(route('dashboard'))->assertSeeInOrder(['Dati utente', 'Segnalazioni rinforzo', 'Assegnazione studenti']);
    $page = Livewire::actingAs($admin)->test('pages::admin.activity-assignments')
        ->assertSee('Rossi Ada')
        ->assertSee('Richiesta allo staff')
        ->assertSee('Senza scelta')
        ->assertSee('Genera piano automatico')
        ->assertSee('Assegnazione multipla')
        ->assertSeeHtml('disabled');

    expect($page->viewData('statistics')->request_count)->toBe(1)
        ->and($page->viewData('statistics')->unrequested_count)->toBe(1)
        ->and($page->viewData('statistics')->student_count)->toBe(1)
        ->and($page->viewData('statistics')->total)->toBe(2);

    $page->assertSee('wire:click="openAssignment('.$student->id.', '.$slot->id.')"', false)
        ->call('openAssignment', $student->id, $slot->id)
        ->assertSee('Assegna un corso di potenziamento')
        ->assertSee('Corso completo')
        ->assertSee('Completo · assegnazione staff')
        ->call('assign', $full->id)
        ->assertHasNoErrors();

    expect($full->students()->count())->toBe(2)
        ->and($page->viewData('statistics')->request_count)->toBe(0);
    $this->assertDatabaseHas('activity_repetition_student', [
        'user_id' => $student->id,
        'activity_repetition_id' => $full->id,
        'origin' => EnrollmentOrigin::STAFF->value,
    ]);
    $this->assertDatabaseHas('activity_assignment_requests', ['user_id' => $student->id, 'schedule_slot_id' => $slot->id]);
});

it('counts selected assignment rows for multiple assignment', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $otherStudent = User::factory()->create();
    $otherStudent->assignRole('student');
    $firstSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $secondSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);

    $page = Livewire::actingAs($admin)->test('pages::admin.activity-assignments')
        ->assertSee('Assegnazione multipla')
        ->assertSeeHtml('wire:model.live="selectedAssignments"')
        ->assertSeeHtml('wire:model.live="selectAllFilteredAssignments"');

    $multipleAssignmentButtonText = function () use ($page): string {
        preg_match('/<button\b(?=[^>]*data-role="multiple-assignment")[^>]*>(.*?)<\/button>/s', $page->html(), $matches);

        return trim(preg_replace('/\s+/', ' ', strip_tags($matches[1] ?? '')) ?? '');
    };

    expect($page->viewData('selectedAssignmentCount'))->toBe(0)
        ->and($multipleAssignmentButtonText())->toBe('Assegnazione multipla')
        ->and($page->html())->toMatch('/<button\b(?=[^>]*data-role="multiple-assignment")(?=[^>]*disabled="disabled")[^>]*>/');

    $page->set('selectedAssignments', [$student->id.':'.$firstSlot->id])
        ->assertSee('(1)');
    expect($page->viewData('selectedAssignmentCount'))->toBe(1)
        ->and($multipleAssignmentButtonText())->toBe('Assegnazione multipla (1)')
        ->and($page->html())->not->toMatch('/<button\b(?=[^>]*data-role="multiple-assignment")(?=[^>]*disabled="disabled")[^>]*>/');

    $page->set('selectedAssignments', [
        $student->id.':'.$firstSlot->id,
        $student->id.':'.$secondSlot->id,
    ])
        ->assertSee('(2)');
    expect($page->viewData('selectedAssignmentCount'))->toBe(2)
        ->and($multipleAssignmentButtonText())->toBe('Assegnazione multipla (2)');

    $page->set('selectedAssignments', [
        $student->id.':'.$firstSlot->id,
        $student->id.':'.$secondSlot->id,
        $otherStudent->id.':'.$firstSlot->id,
    ])
        ->assertSee('(3)');
    expect($page->viewData('selectedAssignmentCount'))->toBe(3)
        ->and($multipleAssignmentButtonText())->toBe('Assegnazione multipla (3)');
});

it('selects every assignment matching the filters across pages', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create(['description' => '3A']);
    $otherClass = SchoolClass::factory()->create(['description' => '4B']);
    $students = collect(range(1, 3))->map(function () use ($schoolClass) {
        $student = User::factory()->create();
        $student->assignRole('student');
        StudentProfile::factory()->create([
            'user_id' => $student->id,
            'school_class_id' => $schoolClass->id,
        ]);

        return $student;
    });
    $otherStudent = User::factory()->create();
    $otherStudent->assignRole('student');
    StudentProfile::factory()->create([
        'user_id' => $otherStudent->id,
        'school_class_id' => $otherClass->id,
    ]);

    $slots = collect();
    foreach (range(1, 5) as $day) {
        foreach ([1, 2] as $slotNumber) {
            $slots->push(ScheduleSlot::factory()->create([
                'day_of_week' => $day,
                'slot_number' => $slotNumber,
            ]));
        }
    }

    $page = Livewire::actingAs($admin)->test('pages::admin.activity-assignments')
        ->set('classId', (string) $schoolClass->id);

    expect($page->viewData('assignments')->total())->toBe(30);

    $page->set('selectAllFilteredAssignments', true);
    expect($page->viewData('selectedAssignmentCount'))->toBe(30)
        ->and(count($page->get('selectedAssignments')))->toBe(30);

    $page->call('setPage', 2);
    expect($page->viewData('assignments')->currentPage())->toBe(2)
        ->and(count($page->get('selectedAssignments')))->toBe(30);

    $remainingAssignments = $students->flatMap(fn ($student) => $slots->map(
        fn (ScheduleSlot $slot) => $student->id.':'.$slot->id,
    ))->reject(fn (string $selection) => $selection === $students->first()->id.':'.$slots->last()->id)
        ->values()->all();
    $page->set('selectedAssignments', $remainingAssignments);
    expect($page->viewData('selectedAssignmentCount'))->toBe(29)
        ->and($page->get('selectAllFilteredAssignments'))->toBeFalse();

    $page->set('selectAllFilteredAssignments', true);
    expect($page->viewData('selectedAssignmentCount'))->toBe(30);

    $page->set('selectAllFilteredAssignments', false);
    expect($page->viewData('selectedAssignmentCount'))->toBe(0)
        ->and($page->get('selectAllFilteredAssignments'))->toBeFalse();

    $page->set('classId', (string) $otherClass->id);
    expect($page->viewData('selectedAssignmentCount'))->toBe(0)
        ->and($page->viewData('assignments')->total())->toBe(10);

    $page->set('selectedAssignments', [$otherStudent->id.':'.$slots->first()->id]);
    expect($page->viewData('selectedAssignmentCount'))->toBe(1)
        ->and($page->get('selectAllFilteredAssignments'))->toBeFalse();
});

it('assigns selected students to a chosen course for each slot', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $firstStudent = User::factory()->create(['name' => 'Ada', 'surname' => 'Rossi']);
    $firstStudent->assignRole('student');
    $secondStudent = User::factory()->create(['name' => 'Luca', 'surname' => 'Bianchi']);
    $secondStudent->assignRole('student');
    $firstSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $secondSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $firstRepetition = ActivityRepetition::factory()->create([
        'activity_id' => Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT])->id,
        'max_students' => 1,
    ]);
    $secondRepetition = ActivityRepetition::factory()->create([
        'activity_id' => Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT])->id,
    ]);
    ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $firstRepetition->id,
        'schedule_slot_id' => $firstSlot->id,
    ]);
    ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $secondRepetition->id,
        'schedule_slot_id' => $secondSlot->id,
    ]);

    $page = Livewire::actingAs($admin)->test('pages::admin.activity-assignments')
        ->set('selectedAssignments', [
            $firstStudent->id.':'.$firstSlot->id,
            $secondStudent->id.':'.$firstSlot->id,
            $firstStudent->id.':'.$secondSlot->id,
        ])
        ->call('openBulkAssignment')
        ->assertSee('Assegnazione multipla')
        ->assertSee('Lunedì')
        ->assertSee('Martedì')
        ->set('bulkRepetitions', [
            $firstSlot->id => (string) $firstRepetition->id,
            $secondSlot->id => (string) $secondRepetition->id,
        ])
        ->assertSee('2/1 posti')
        ->assertSee('La capienza verrà superata')
        ->call('previewBulkAssignment')
        ->assertHasNoErrors()
        ->assertSee('Verificato');

    expect($page->get('bulkPreviewReady'))->toBeTrue();

    $page->set('selectedAssignments', [$firstStudent->id.':'.$firstSlot->id]);
    expect($page->get('bulkPreviewReady'))->toBeFalse();

    $page->set('selectedAssignments', [
        $firstStudent->id.':'.$firstSlot->id,
        $secondStudent->id.':'.$firstSlot->id,
        $firstStudent->id.':'.$secondSlot->id,
    ])->set('bulkRepetitions', [
        $firstSlot->id => (string) $firstRepetition->id,
        $secondSlot->id => (string) $secondRepetition->id,
    ])->call('previewBulkAssignment')->assertHasNoErrors();

    $page->set('bulkRepetitions.'.$firstSlot->id, '');
    expect($page->get('bulkPreviewReady'))->toBeFalse();

    $page->set('bulkRepetitions.'.$firstSlot->id, (string) $firstRepetition->id)
        ->call('previewBulkAssignment')
        ->assertHasNoErrors();
    $page->call('confirmBulkAssignment')->assertHasNoErrors();

    foreach ([
        [$firstStudent, $firstRepetition],
        [$secondStudent, $firstRepetition],
        [$firstStudent, $secondRepetition],
    ] as [$student, $repetition]) {
        $this->assertDatabaseHas('activity_repetition_student', [
            'user_id' => $student->id,
            'activity_repetition_id' => $repetition->id,
            'origin' => EnrollmentOrigin::STAFF->value,
        ]);
    }

    expect($page->get('selectedAssignments'))->toBe([])
        ->and($page->get('showBulkAssignment'))->toBeFalse();
});

it('does not apply a bulk assignment if any selected course is invalid', function () {
    $firstStudent = User::factory()->create();
    $firstStudent->assignRole('student');
    $secondStudent = User::factory()->create();
    $secondStudent->assignRole('student');
    $firstSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $secondSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $validRepetition = ActivityRepetition::factory()->create([
        'activity_id' => Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT])->id,
    ]);
    $wrongSlotRepetition = ActivityRepetition::factory()->create([
        'activity_id' => Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT])->id,
    ]);
    ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $validRepetition->id,
        'schedule_slot_id' => $firstSlot->id,
    ]);
    ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $wrongSlotRepetition->id,
        'schedule_slot_id' => $firstSlot->id,
    ]);

    $assignments = [
        ['user_id' => $firstStudent->id, 'repetition_id' => $validRepetition->id, 'slot_id' => $firstSlot->id],
        ['user_id' => $secondStudent->id, 'repetition_id' => $wrongSlotRepetition->id, 'slot_id' => $secondSlot->id],
    ];

    expect(app(ActivityAssignmentService::class)->previewMany($assignments))
        ->toHaveKey($secondStudent->id.':'.$secondSlot->id);
    expect(fn () => app(ActivityAssignmentService::class)->assignMany($assignments))
        ->toThrow(ValidationException::class);

    $this->assertDatabaseMissing('activity_repetition_student', [
        'user_id' => $firstStudent->id,
        'activity_repetition_id' => $validRepetition->id,
    ]);
    $this->assertDatabaseMissing('activity_repetition_student', [
        'user_id' => $secondStudent->id,
        'activity_repetition_id' => $wrongSlotRepetition->id,
    ]);
});

it('filters the assignment queue by status, student, day, slot, and class', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $requestedStudent = User::factory()->create(['name' => 'Ada', 'surname' => 'Rossi']);
    $requestedStudent->assignRole('student');
    $requestedClass = SchoolClass::factory()->create(['description' => '3A']);
    StudentProfile::factory()->create(['user_id' => $requestedStudent->id, 'school_class_id' => $requestedClass->id]);
    $unrequestedStudent = User::factory()->create(['name' => 'Luca', 'surname' => 'Bianchi']);
    $unrequestedStudent->assignRole('student');
    $unrequestedClass = SchoolClass::factory()->create(['description' => '2B']);
    StudentProfile::factory()->create(['user_id' => $unrequestedStudent->id, 'school_class_id' => $unrequestedClass->id]);
    $requestedSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $occupiedSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 2]);
    $occupiedRepetition = ActivityRepetition::factory()->create();
    $occupiedRepetition->students()->attach($requestedStudent);
    ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $occupiedRepetition->id,
        'schedule_slot_id' => $occupiedSlot->id,
    ]);
    DB::table('activity_assignment_requests')->insert([
        'user_id' => $requestedStudent->id,
        'schedule_slot_id' => $requestedSlot->id,
    ]);

    $page = Livewire::actingAs($admin)->test('pages::admin.activity-assignments');

    $page->set('status', 'requested')
        ->assertSee('Rossi Ada')
        ->assertDontSee('Bianchi Luca')
        ->set('status', 'unrequested')
        ->assertSee('Bianchi Luca')
        ->assertDontSee('Rossi Ada')
        ->set('status', 'all')
        ->set('search', 'Rossi')
        ->assertSee('Rossi Ada')
        ->assertDontSee('Bianchi Luca')
        ->set('search', '')
        ->set('status', 'requested')
        ->set('day', '1')
        ->assertSee('Rossi Ada')
        ->assertDontSee('Bianchi Luca')
        ->set('day', '')
        ->set('status', 'all')
        ->set('slotNumber', '2')
        ->assertSee('Bianchi Luca')
        ->assertDontSee('Rossi Ada')
        ->set('slotNumber', '')
        ->set('status', 'requested')
        ->set('classId', (string) $requestedClass->id)
        ->assertSee('Rossi Ada')
        ->assertDontSee('Bianchi Luca');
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
    expect($adminPage->viewData('statistics')->request_count)->toBe(1);
    Livewire::actingAs($admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
    ])->call('addStudent', $student->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('statistics')->request_count)->toBe(0);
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
    expect($adminPage->viewData('statistics')->request_count)->toBe(1);
    Livewire::actingAs($student)->test('pages::student.course-selection')->assertSee('In attesa di assegnazione');
    Livewire::actingAs($student)->test('pages::student.schedule')->assertSee('In attesa di assegnazione');

    Livewire::actingAs($admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $activity, 'repetition' => $repetition,
    ])->call('addStudent', $student->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('statistics')->request_count)->toBe(0);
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
    expect($adminPage->viewData('statistics')->request_count)->toBe(2);
    Livewire::actingAs($admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $first->activity, 'repetition' => $first,
    ])->call('removeStudent', $student->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('statistics')->request_count)->toBe(2);
    Livewire::actingAs($admin)->test('pages::activities.repetition-students', [
        'activityType' => ActivityType::ENRICHMENT, 'activity' => $second->activity, 'repetition' => $second,
    ])->call('removeStudent', $student->id)->assertHasNoErrors();
    $adminPage->refresh();
    expect($adminPage->viewData('statistics')->request_count)->toBe(3);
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
        ->call('openAssignment', $student->id, $other->id)
        ->assertHasErrors('selection')
        ->assertSee('Questo slot è già occupato.')
        ->call('openAssignment', $student->id, $slot->id)
        ->assertHasNoErrors('selection')
        ->assertSee('Nessun corso di potenziamento compatibile per questo slot.');

    $service = app(ActivityAssignmentService::class);
    expect(fn () => $service->assign($student->id, $conflicting->id, EnrollmentOrigin::STAFF, false, $slot->id))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->assign($student->id, $incompatible->id, EnrollmentOrigin::STAFF, false, $slot->id))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $conflicting->id]);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $incompatible->id]);
});
