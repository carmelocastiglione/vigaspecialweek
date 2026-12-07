<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\Classroom;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

it('gates each personal schedule and its sidebar independently by publication and role', function (string $role, string $routeName, string $component, string $setting, string $otherSetting, string $otherRole) {
    $user = User::factory()->create();
    $user->assignRole($role);
    $other = User::factory()->create();
    $other->assignRole($otherRole);
    $settings = app(SettingsService::class);
    $settings->set($otherSetting, true);

    $this->get(route($routeName))->assertRedirect(route('login'));
    $this->actingAs($user)->get(route('dashboard'))->assertDontSee(route($routeName));
    $this->get(route($routeName))->assertForbidden();
    Livewire::actingAs($user)->test($component)->assertForbidden();

    $settings->set($setting, true);
    $this->actingAs($other)->get(route($routeName))->assertForbidden();
    Livewire::actingAs($other)->test($component)->assertForbidden();
    $this->actingAs($user)->get(route('dashboard'))->assertSee(route($routeName));
    $this->get(route($routeName))->assertOk()->assertSee('Il mio orario');
    $board = Livewire::actingAs($user)->test($component)->assertSee('Nessuno slot disponibile.');

    $settings->set($setting, false);
    $board->call('$refresh')->assertForbidden();
    $this->actingAs($user)->get(route('dashboard'))->assertDontSee(route($routeName));

    $settings->set($setting, true);
    $board = Livewire::actingAs($user)->test($component);
    $user->removeRole($role);
    $board->call('$refresh')->assertForbidden();
})->with([
    'student' => ['student', 'student.schedule', 'pages::student.schedule', SettingsService::STUDENT_SCHEDULE_PUBLISHED, SettingsService::TEACHER_SCHEDULE_PUBLISHED, 'teacher'],
    'teacher' => ['teacher', 'teacher.schedule', 'pages::teacher.schedule', SettingsService::TEACHER_SCHEDULE_PUBLISHED, SettingsService::STUDENT_SCHEDULE_PUBLISHED, 'student'],
]);

it('shows an empty personal timetable when slots exist but no activities are assigned', function (string $role, string $component, string $setting) {
    app(SettingsService::class)->set($setting, true);
    $user = User::factory()->create();
    $user->assignRole($role);
    ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);

    Livewire::actingAs($user)->test($component)
        ->assertSee('Nessuna attività assegnata nel tuo orario.')
        ->assertSee('Lunedì')->assertSee('08:00–09:00')->assertDontSee('Sabato');
})->with([
    'student' => ['student', 'pages::student.schedule', SettingsService::STUDENT_SCHEDULE_PUBLISHED],
    'teacher' => ['teacher', 'pages::teacher.schedule', SettingsService::TEACHER_SCHEDULE_PUBLISHED],
]);

it('shows only the current student’s assigned repetitions in a read-only timetable', function () {
    app(SettingsService::class)->set(SettingsService::STUDENT_SCHEDULE_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $otherStudent = User::factory()->create();
    $otherStudent->assignRole('student');
    $teacher = User::factory()->create(['name' => 'Laura', 'surname' => 'Verdi']);
    $room = Classroom::create(['internal_id' => 'A1', 'description' => 'Laboratorio']);
    $monday = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT, 'title' => 'Musica', 'user_id' => $teacher->id]);
    $repetition = ActivityRepetition::factory()->create(['activity_id' => $activity->id, 'name' => 'Gruppo A']);
    $repetition->students()->attach($student->id);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetition->id, 'schedule_slot_id' => $monday->id, 'classroom_id' => $room->id]);
    $otherActivity = Activity::factory()->create(['title' => 'Attività riservata']);
    $otherRepetition = ActivityRepetition::factory()->create(['activity_id' => $otherActivity->id]);
    $otherRepetition->students()->attach($otherStudent->id);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $otherRepetition->id, 'schedule_slot_id' => $monday->id]);
    $remedial = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL, 'title' => 'Matematica']);
    $remedialGroup = ActivityRepetition::factory()->create(['activity_id' => $remedial->id]);
    $remedialGroup->students()->attach($student->id);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $remedialGroup->id, 'schedule_slot_id' => $monday->id]);

    $board = Livewire::actingAs($student)->test('pages::student.schedule')
        ->assertSee('Lunedì')->assertDontSee('Sabato')->assertSee('08:00–09:00')
        ->assertSee('Musica')->assertSee('Matematica')->assertSee('Gruppo A')->assertSee('Verdi Laura')
        ->assertSee('Laboratorio (A1)')->assertSee('Aula non assegnata')
        ->assertDontSee('Attività riservata')->assertDontSee('Assegna')->assertDontSee('Modifica assegnazione');

    $saturday = ScheduleSlot::factory()->create(['day_of_week' => 6, 'slot_number' => 2]);
    $board->refresh()->assertSee('Sabato');
    $saturday->delete();
    $board->refresh()->assertDontSee('Sabato');
});

it('shows only the current student’s pending assignment requests in their timetable', function () {
    app(SettingsService::class)->set(SettingsService::STUDENT_SCHEDULE_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $otherStudent = User::factory()->create();
    $requestedSlot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $otherSlot = ScheduleSlot::factory()->create(['day_of_week' => 2, 'slot_number' => 1]);
    DB::table('activity_assignment_requests')->insert([
        ['user_id' => $student->id, 'schedule_slot_id' => $requestedSlot->id],
        ['user_id' => $otherStudent->id, 'schedule_slot_id' => $otherSlot->id],
    ]);

    $board = Livewire::actingAs($student)->test('pages::student.schedule')
        ->assertSee('In attesa di assegnazione')->assertDontSee('Annulla richiesta');
    $requestedCell = explode('</td>', explode('wire:key="cell-1-1"', $board->html(), 2)[1], 2)[0];
    $otherCell = explode('</td>', explode('wire:key="cell-1-2"', $board->html(), 2)[1], 2)[0];
    expect($requestedCell)->toContain('In attesa di assegnazione', 'bg-sky-50');
    expect($otherCell)->not->toContain('In attesa di assegnazione');

    DB::table('activity_assignment_requests')->where('user_id', $student->id)->delete();
    $board->refresh()->assertDontSee('In attesa di assegnazione');
});

it('shows teachers only their effective assignments including secondary teachers and overrides', function () {
    app(SettingsService::class)->set(SettingsService::TEACHER_SCHEDULE_PUBLISHED, true);
    $teacher = User::factory()->create(['name' => 'Laura', 'surname' => 'Verdi']);
    $teacher->assignRole('teacher');
    $otherTeacher = User::factory()->create();
    $room = Classroom::create(['internal_id' => 'A1', 'description' => 'Laboratorio']);
    $slot = ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1]);
    $base = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL, 'title' => 'Docente attività', 'user_id' => $teacher->id]);
    $baseGroup = ActivityRepetition::factory()->create(['activity_id' => $base->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $baseGroup->id, 'schedule_slot_id' => $slot->id, 'classroom_id' => $room->id]);
    $override = Activity::factory()->create(['title' => 'Docente sostituito', 'user_id' => $teacher->id]);
    $overrideGroup = ActivityRepetition::factory()->create(['activity_id' => $override->id, 'user_id' => $otherTeacher->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $overrideGroup->id, 'schedule_slot_id' => $slot->id]);
    $secondary = Activity::factory()->create(['title' => 'Secondo docente', 'secondary_user_id' => $teacher->id]);
    $secondaryGroup = ActivityRepetition::factory()->create(['activity_id' => $secondary->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $secondaryGroup->id, 'schedule_slot_id' => $slot->id]);
    $slotOverride = Activity::factory()->create(['title' => 'Docente dello slot', 'user_id' => $otherTeacher->id]);
    $slotGroup = ActivityRepetition::factory()->create(['activity_id' => $slotOverride->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $slotGroup->id, 'schedule_slot_id' => $slot->id, 'user_id' => $teacher->id]);
    $repetitionActivity = Activity::factory()->create(['title' => 'Docente della ripetizione']);
    $repetitionGroup = ActivityRepetition::factory()->create(['activity_id' => $repetitionActivity->id, 'user_id' => $teacher->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $repetitionGroup->id, 'schedule_slot_id' => $slot->id]);
    $secondaryOverride = Activity::factory()->create(['title' => 'Secondo docente sostituito', 'secondary_user_id' => $teacher->id]);
    $secondaryOverrideGroup = ActivityRepetition::factory()->create(['activity_id' => $secondaryOverride->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $secondaryOverrideGroup->id, 'schedule_slot_id' => $slot->id, 'secondary_user_id' => $otherTeacher->id]);
    $slotSecondary = Activity::factory()->create(['title' => 'Secondo docente dello slot']);
    $slotSecondaryGroup = ActivityRepetition::factory()->create(['activity_id' => $slotSecondary->id]);
    ActivityRepetitionSlot::factory()->create(['activity_repetition_id' => $slotSecondaryGroup->id, 'schedule_slot_id' => $slot->id, 'secondary_user_id' => $teacher->id]);

    Livewire::actingAs($teacher)->test('pages::teacher.schedule')
        ->assertSee('Docente attività')->assertSee('Secondo docente')->assertSee('Docente dello slot')
        ->assertSee('Docente della ripetizione')->assertSee('Secondo docente dello slot')
        ->assertDontSee('Docente sostituito')->assertDontSee('Secondo docente sostituito')
        ->assertSee('Laboratorio (A1)')->assertSee('Aula non assegnata')
        ->assertDontSee('Assegna')->assertDontSee('Modifica assegnazione');
});
