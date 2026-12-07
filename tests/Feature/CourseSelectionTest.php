<?php

use App\Enums\ActivityType;
use App\Enums\EnrollmentOrigin;
use App\Enums\Track;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\Classroom;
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

it('lists the current student favorites first and marks each matching repetition', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $otherStudent = User::factory()->create();
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $otherFavorite = Activity::factory()->create(['title' => 'Preferita di altri']);
    $favorite = Activity::factory()->create(['title' => 'Preferita personale']);
    $normal = Activity::factory()->create(['title' => 'Corso normale']);
    $otherStudent->likedActivities()->attach($otherFavorite);
    $student->likedActivities()->attach($favorite);

    $otherRepetition = ActivityRepetition::factory()->create(['activity_id' => $otherFavorite->id]);
    $firstFavorite = ActivityRepetition::factory()->create(['activity_id' => $favorite->id, 'name' => 'Gruppo uno']);
    $normalRepetition = ActivityRepetition::factory()->create(['activity_id' => $normal->id]);
    $secondFavorite = ActivityRepetition::factory()->create(['activity_id' => $favorite->id, 'name' => 'Gruppo due']);
    $fullFavorite = ActivityRepetition::factory()->create(['activity_id' => $favorite->id, 'name' => 'Gruppo completo', 'max_students' => 1]);
    $fullFavorite->students()->attach($otherStudent);
    foreach ([$otherRepetition, $firstFavorite, $normalRepetition, $secondFavorite, $fullFavorite] as $repetition) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    }

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $slot->id)
        ->assertSeeInOrder(['Gruppo uno', 'Gruppo due', 'Preferita di altri', 'Corso normale', 'Assegnami a un corso scelto dallo staff', 'Ho capito'])
        ->assertDontSee('Gruppo completo');
    expect(substr_count($page->html(), 'Attività preferita'))->toBe(2);
    $otherCard = explode('wire:key="available-'.$otherRepetition->id.'"', $page->html(), 2)[1];
    $otherCard = explode('wire:key="available-'.$normalRepetition->id.'"', $otherCard, 2)[0];
    expect($otherCard)->not->toContain('Attività preferita');

    $student->likedActivities()->detach($favorite);
    $page->call('openCourseSelection', $slot->id)
        ->assertSeeInOrder(['Preferita di altri', 'Gruppo uno', 'Corso normale', 'Gruppo due'])
        ->assertDontSee('Attività preferita');
});

it('shows expandable descriptions without displaying seat counts in course selection', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $activity = Activity::factory()->create(['title' => 'Corso descritto', 'description' => "Prima riga\nDettagli <script>"]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'max_students' => 25]);
    $withoutDescription = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['description' => null])->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $withoutDescription->id, 'schedule_slot_id' => $slot->id]);

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $slot->id)
        ->assertSee('Mostra descrizione')
        ->assertSee('Dettagli &lt;script&gt;', false)
        ->assertDontSee('Dettagli <script>', false)
        ->assertDontSee('0 / 25 posti');

    $withDescription = explode('wire:key="available-'.$repetition->id.'"', $page->html(), 2)[1];
    $withoutDescriptionCard = explode('wire:key="available-'.$withoutDescription->id.'"', $withDescription, 2)[1];
    $withDescription = explode('wire:key="available-'.$withoutDescription->id.'"', $withDescription, 2)[0];
    expect($withDescription)->toContain('<details>', '<summary', 'Prima riga', 'Dettagli &lt;script&gt;')
        ->and($withoutDescriptionCard)->not->toContain('<details>');
});

it('hides repetition numbers while preserving names in the timetable and selection modal', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $occupied = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $free = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    $assigned = ActivityRepetition::factory()->create(['name' => null, 'repetition' => 71]);
    $assignedNamed = ActivityRepetition::factory()->create(['name' => 'Gruppo assegnato', 'repetition' => 72]);
    $available = ActivityRepetition::factory()->create(['name' => null, 'repetition' => 73]);
    $availableNamed = ActivityRepetition::factory()->create(['name' => 'Gruppo disponibile', 'repetition' => 74]);
    $assigned->students()->attach($student);
    $assignedNamed->students()->attach($student);
    foreach ([[$assigned, $occupied], [$assignedNamed, $occupied], [$available, $free], [$availableNamed, $free]] as [$repetition, $slot]) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    }

    Livewire::actingAs($student)->test('pages::student.course-selection')
        ->assertSee('Gruppo assegnato')->assertDontSee('Ripetizione 71')->assertDontSee('Ripetizione 72')
        ->call('openCourseSelection', $free->id)
        ->assertSee('Gruppo disponibile')->assertDontSee('Ripetizione 73')->assertDontSee('Ripetizione 74')
        ->assertDontSee('Ripetizione senza nome');
});

it('shows every conflicting day and time and prevents selecting overlapping repetitions', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $availableSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $remedialSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    $enrichmentSlot = ScheduleSlot::factory()->create(['day_of_week' => 3, 'slot_number' => 1, 'start_time' => '10:00:00', 'end_time' => '11:00:00']);
    $remedial = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL])->id]);
    $enrichment = ActivityRepetition::factory()->create();
    $remedial->students()->attach($student);
    $enrichment->students()->attach($student);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $remedial->id, 'schedule_slot_id' => $remedialSlot->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $enrichment->id, 'schedule_slot_id' => $enrichmentSlot->id]);
    $conflicting = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Corso con conflitti'])->id]);
    $full = ActivityRepetition::factory()->create(['max_students' => 1, 'activity_id' => Activity::factory()->create(['title' => 'Corso pieno con conflitto'])->id]);
    $full->students()->attach(User::factory()->create());
    $available = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Corso libero'])->id]);
    foreach ([[$conflicting, $availableSlot], [$conflicting, $remedialSlot], [$conflicting, $enrichmentSlot], [$full, $availableSlot], [$full, $remedialSlot], [$available, $availableSlot]] as [$repetition, $slot]) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);
    }

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $availableSlot->id)
        ->assertSee('Corso con conflitti')->assertDontSee('Corso pieno con conflitto')->assertSee('Corso libero')
        ->assertSee("Sovrapposizione con un'altra attività già assegnata (Martedì 09:00–10:00; Mercoledì 10:00–11:00)", false)
        ->assertDontSee('wire:click="enroll('.$conflicting->id.')"', false)
        ->assertDontSee('wire:click="enroll('.$full->id.')"', false)
        ->assertSee('wire:click="enroll('.$available->id.')"', false);

    $page->call('enroll', $conflicting->id)->assertHasErrors('selection')->assertSee('Il corso si sovrappone');
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $conflicting->id]);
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
    $enrichment->students()->attach($student, ['origin' => EnrollmentOrigin::STUDENT->value]);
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

it('hides course selection in every third slot while showing assigned activities', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $firstThirdSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 3]);
    $secondThirdSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 3]);
    $assignedThirdSlot = ScheduleSlot::factory()->create(['day_of_week' => 3, 'slot_number' => 3]);
    $otherSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 4]);
    $assigned = ActivityRepetition::factory()->create([
        'activity_id' => Activity::factory()->create(['title' => 'Attività assegnata nello slot 3'])->id,
    ]);
    $assigned->students()->attach($student, ['origin' => EnrollmentOrigin::STUDENT->value]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $assigned->id, 'schedule_slot_id' => $assignedThirdSlot->id]);

    Livewire::actingAs($student)->test('pages::student.course-selection')
        ->assertSee('Attività assegnata nello slot 3')
        ->assertSee('wire:click="unenroll('.$assigned->id.')"', false)
        ->assertDontSee('wire:click="openCourseSelection('.$firstThirdSlot->id.')"', false)
        ->assertDontSee('wire:click="openCourseSelection('.$secondThirdSlot->id.')"', false)
        ->assertDontSee('wire:click="openCourseSelection('.$assignedThirdSlot->id.')"', false)
        ->assertSee('wire:click="openCourseSelection('.$otherSlot->id.')"', false)
        ->call('unenroll', $assigned->id)
        ->assertHasNoErrors()
        ->assertDontSee('wire:click="openCourseSelection('.$assignedThirdSlot->id.')"', false);
});

it('shows only assigned courses on the timetable and opens the selected slot choices in a modal', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $tuesday = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $wednesday = ScheduleSlot::factory()->create(['day_of_week' => 3, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $room = Classroom::create(['internal_id' => 'A1', 'description' => 'Laboratorio']);
    $remedial = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL, 'title' => 'Rinforzo assegnato'])->id]);
    $enrolled = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Potenziamento assegnato'])->id]);
    $available = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Corso disponibile'])->id]);
    $other = ActivityRepetition::factory()->create(['activity_id' => Activity::factory()->create(['title' => 'Corso altro giorno'])->id]);
    $remedial->students()->attach($student);
    $enrolled->students()->attach($student, ['origin' => EnrollmentOrigin::STUDENT->value]);
    foreach ([[$remedial, $monday], [$enrolled, $tuesday], [$available, $wednesday], [$other, $monday]] as [$repetition, $slot]) {
        ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id, 'classroom_id' => $room->id]);
    }

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->assertSee('Rinforzo assegnato')->assertSee('Potenziamento assegnato')
        ->assertSee('Annulla iscrizione')->assertDontSee('Corso disponibile')->assertDontSee('Corso altro giorno')
        ->assertDontSee('Laboratorio')->assertDontSee('Aula non assegnata')
        ->call('openCourseSelection', $monday->id)
        ->assertSee('Corso altro giorno')->assertSee('Sovrapposizione con')
        ->assertDontSee('Corso disponibile')
        ->call('openCourseSelection', $wednesday->id)
        ->assertSet('showCourseSelection', true)
        ->assertSee('Corso disponibile')->assertDontSee('Corso altro giorno')->assertDontSee('Laboratorio')->assertDontSee('Aula non assegnata')
        ->call('enroll', $available->id)
        ->assertHasNoErrors()->assertSet('showCourseSelection', false)->assertSee('Corso disponibile');

    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $available->id]);
    $page->call('unenroll', $remedial->id)->assertForbidden();
});

it('offers a staff assignment when a slot has no courses and clears stale errors when opening the modal', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $unscheduled = ActivityRepetition::factory()->create();

    Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('enroll', $unscheduled->id)->assertHasErrors('selection')
        ->call('openCourseSelection', $slot->id)->assertHasNoErrors()
        ->assertSet('showCourseSelection', true)
        ->assertSee('Assegnami a un corso scelto dallo staff')
        ->assertSee('Non ho trovato nessun corso di mio gradimento o disponibile.')
        ->assertSee('Sono consapevole del fatto che non potrò modificare il corso che verrà scelto per me.')
        ->assertSee('Ho capito')
        ->assertDontSee('Nessun corso disponibile per questo slot.');
});

it('hides full courses until a seat becomes available', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $enrolledStudent = User::factory()->create();
    $slot = ScheduleSlot::factory()->create();
    $full = ActivityRepetition::factory()->create([
        'activity_id' => Activity::factory()->create(['title' => 'Corso completo'])->id,
        'max_students' => 1,
    ]);
    $full->students()->attach($enrolledStudent);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $full->id, 'schedule_slot_id' => $slot->id]);

    $page = Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $slot->id)
        ->assertDontSee('Corso completo')
        ->assertSee('Assegnami a un corso scelto dallo staff')
        ->assertDontSee('Nessun corso disponibile per questo slot.');

    $full->students()->detach($enrolledStudent);
    $page->call('openCourseSelection', $slot->id)
        ->assertSee('Corso completo')
        ->assertDontSee('Nessun corso disponibile per questo slot.')
        ->assertSee('wire:click="enroll('.$full->id.')"', false);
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
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $first->id, 'origin' => EnrollmentOrigin::STUDENT->value]);
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $second->id]);

    $page->call('unenroll', $first->id)->assertHasNoErrors();
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $first->id]);
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $profile->user_id, 'activity_repetition_id' => $second->id]);
});

it('does not let students cancel a course they did not choose themselves', function (?string $origin) {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $repetition = ActivityRepetition::factory()->create();
    $repetition->students()->attach($student, ['origin' => $origin]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $slot->id]);

    Livewire::actingAs($student)->test('pages::student.course-selection')
        ->assertDontSee('wire:click="unenroll('.$repetition->id.')"', false)
        ->call('unenroll', $repetition->id)->assertHasErrors('selection');
    $this->assertDatabaseHas('activity_repetition_student', [
        'user_id' => $student->id,
        'activity_repetition_id' => $repetition->id,
        'origin' => $origin,
    ]);
})->with([
    'staff' => [EnrollmentOrigin::STAFF->value],
    'algorithm' => [EnrollmentOrigin::ALGORITHM->value],
    'unknown legacy origin' => [null],
]);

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
        ->assertSee('Rinforzo matematica')->call('openCourseSelection', $otherSlot->id)
        ->assertDontSee('wire:key="available-'.$full->id.'"', false)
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
        ->call('openCourseSelection', $overlappingSlot->id)
        ->assertSee("Sovrapposizione con un'altra attività già assegnata (Lunedì 09:00–10:00)", false)
        ->assertDontSee('wire:click="enroll('.$overlapping->id.')"', false)
        ->call('enroll', $overlapping->id)->assertHasErrors('selection')->assertSee('Il corso si sovrappone')
        ->call('enroll', $restricted->id)->assertHasErrors('selection')->assertSee('Questo corso non è disponibile');
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $overlapping->id]);
    $this->assertDatabaseMissing('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $restricted->id]);
});

it('allows consecutive slots that meet without overlapping', function () {
    app(SettingsService::class)->set(SettingsService::COURSE_SELECTION_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $first = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:30:00']);
    $next = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 2, 'start_time' => '09:30:00', 'end_time' => '10:30:00']);
    $assigned = ActivityRepetition::factory()->create();
    $assigned->students()->attach($student);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $assigned->id, 'schedule_slot_id' => $first->id]);
    $available = ActivityRepetition::factory()->create();
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $available->id, 'schedule_slot_id' => $next->id]);

    Livewire::actingAs($student)->test('pages::student.course-selection')
        ->call('openCourseSelection', $next->id)
        ->assertSee('wire:click="enroll('.$available->id.')"', false)
        ->call('enroll', $available->id)->assertHasNoErrors();
    $this->assertDatabaseHas('activity_repetition_student', ['user_id' => $student->id, 'activity_repetition_id' => $available->id]);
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
