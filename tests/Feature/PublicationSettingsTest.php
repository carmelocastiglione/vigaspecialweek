<?php

use App\Models\Activity;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

it('allows only administrators to toggle each publication independently', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $settings = app(SettingsService::class);
    $keys = [
        SettingsService::LIKES_PUBLISHED,
        SettingsService::RECOMMENDATIONS_PUBLISHED,
        SettingsService::TEACHER_SCHEDULE_PUBLISHED,
        SettingsService::STUDENT_SCHEDULE_PUBLISHED,
    ];

    $this->actingAs($student)->get(route('settings.admin.publication'))->assertForbidden();
    Livewire::actingAs($student)->test('pages::settings.admin.publication')->assertForbidden();

    $component = Livewire::actingAs($admin)->test('pages::settings.admin.publication');
    foreach ($keys as $key) {
        expect($settings->isPublished($key))->toBeFalse();
        $component->call('toggle', $key)->assertHasNoErrors();
        expect($settings->isPublished($key))->toBeTrue();
    }

    $component->call('toggle', SettingsService::LIKES_PUBLISHED)->assertHasNoErrors();
    expect($settings->isPublished(SettingsService::LIKES_PUBLISHED))->toBeFalse();
    expect($settings->isPublished(SettingsService::RECOMMENDATIONS_PUBLISHED))->toBeTrue();
    $component->call('toggle', SettingsService::MAINTENANCE_MODE_KEY)->assertStatus(422);
    expect($settings->isMaintenanceModeEnabled())->toBeFalse();
});

it('blocks and restores the student and teacher pages according to their respective flags', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $teacher = TeacherProfile::factory()->create();
    $teacher->user->assignRole('teacher');
    $assignment = $teacher->teachingAssignments()->create([
        'school_class_id' => SchoolClass::factory()->create()->id,
        'subject_id' => Subject::factory()->create()->id,
    ]);
    $activity = Activity::factory()->create();
    $settings = app(SettingsService::class);

    $this->actingAs($student)->get(route('student.activities'))->assertForbidden();
    $this->get(route('student.activities.show', $activity))->assertForbidden();
    $this->actingAs($teacher->user)->get(route('teacher.activities'))->assertForbidden();
    $this->get(route('teacher.classes'))->assertForbidden();
    $this->get(route('teacher.classes.show', $assignment))->assertForbidden();

    $settings->set(SettingsService::LIKES_PUBLISHED, true);
    $this->actingAs($student)->get(route('student.activities'))->assertOk();
    $this->get(route('student.activities.show', $activity))->assertOk();
    $this->actingAs($teacher->user)->get(route('teacher.activities'))->assertOk();
    $this->get(route('teacher.classes'))->assertForbidden();
    $settings->set(SettingsService::RECOMMENDATIONS_PUBLISHED, true);
    $this->get(route('teacher.classes'))->assertOk();
    $this->get(route('teacher.classes.show', $assignment))->assertOk();
});

it('rejects stale Livewire actions after a feature is unpublished without deleting data', function () {
    $settings = app(SettingsService::class);
    $settings->set(SettingsService::LIKES_PUBLISHED, true);
    $settings->set(SettingsService::RECOMMENDATIONS_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create();
    $student->likedActivities()->attach($activity);
    $teacher = TeacherProfile::factory()->create();
    $teacher->user->assignRole('teacher');
    $class = SchoolClass::factory()->create();
    $assignment = $teacher->teachingAssignments()->create([
        'school_class_id' => $class->id,
        'subject_id' => Subject::factory()->create()->id,
    ]);
    $profile = StudentProfile::factory()->create(['school_class_id' => $class->id]);
    $assignment->recommendedStudents()->attach($profile);

    $studentPage = Livewire::actingAs($student)->test('pages::student.activities');
    $details = Livewire::actingAs($student)->test('pages::student.activity-details', ['activity' => $activity]);
    $button = Livewire::actingAs($student)->test('activity-like-button', ['activity' => $activity, 'likedByCurrentUser' => true]);
    $teacherPage = Livewire::actingAs($teacher->user)->test('pages::teacher.class-details', ['assignment' => $assignment->id]);
    $settings->set(SettingsService::LIKES_PUBLISHED, false);
    $settings->set(SettingsService::RECOMMENDATIONS_PUBLISHED, false);

    Livewire::actingAs($student);
    $studentPage->call('unlike', $activity->id)->assertForbidden();
    $details->call('unlike')->assertForbidden();
    $button->call('unlike')->assertForbidden();
    Livewire::actingAs($teacher->user);
    $teacherPage->call('removeRecommendation', $profile->id)->assertForbidden();
    $this->assertDatabaseHas('activity_likes', ['user_id' => $student->id, 'activity_id' => $activity->id]);
    $this->assertDatabaseHas('recovery_recommendations', ['teaching_assignment_id' => $assignment->id, 'student_profile_id' => $profile->id]);
});

it('shows publication states to admins and hides unpublished features from user dashboards', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $student = User::factory()->create();
    $student->assignRole('student');
    $settings = app(SettingsService::class);
    $settings->set(SettingsService::TEACHER_SCHEDULE_PUBLISHED, true);

    $this->actingAs($admin)->get(route('admin.likes'))->assertOk()
        ->assertSeeText('Like alle attività: non pubblicato.')
        ->assertSee('var(--color-yellow-50)', false)
        ->assertSee(route('settings.admin.publication'));
    $this->get(route('admin.recovery-recommendations'))->assertOk()->assertSeeText('Segnalazioni rinforzo: non pubblicato.');
    $this->get(route('admin.schedule'))->assertOk()
        ->assertSeeText('Orario docenti: pubblicazione attiva.')
        ->assertSeeText('Orario studenti: non pubblicato.')
        ->assertSee('var(--color-green-50)', false)
        ->assertSee('var(--color-yellow-50)', false)
        ->assertDontSeeText('Le pagine orario per docenti e studenti saranno disponibili in futuro.');
    $this->get(route('settings.admin.publication'))
        ->assertDontSeeText('Le pagine orario per docenti e studenti saranno disponibili in futuro.');
    $settings->set(SettingsService::LIKES_PUBLISHED, true);
    $settings->set(SettingsService::RECOMMENDATIONS_PUBLISHED, true);
    $this->get(route('admin.likes'))->assertSeeText('Like alle attività: pubblicazione attiva.')
        ->assertSee('var(--color-green-50)', false);
    $this->get(route('admin.recovery-recommendations'))->assertSeeText('Segnalazioni rinforzo: pubblicazione attiva.');

    $settings->set(SettingsService::LIKES_PUBLISHED, false);
    $settings->set(SettingsService::RECOMMENDATIONS_PUBLISHED, false);
    $this->actingAs($teacher)->get(route('dashboard'))->assertOk()
        ->assertDontSeeText('Riepilogo recuperi')->assertDontSeeText('Le mie attività');
    $this->actingAs($student)->get(route('dashboard'))->assertOk()->assertDontSeeText('Le mie attività preferite');
    $this->get(route('home'))->assertDontSee(route('student.activities'));
});

it('shows the teacher menu only when at least one of its features is published', function (bool $likes, bool $recommendations) {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $settings = app(SettingsService::class);
    $settings->set(SettingsService::LIKES_PUBLISHED, $likes);
    $settings->set(SettingsService::RECOMMENDATIONS_PUBLISHED, $recommendations);
    $settings->set(SettingsService::TEACHER_SCHEDULE_PUBLISHED, false);

    $response = $this->actingAs($teacher)->get(route('dashboard'))->assertOk();
    if ($likes || $recommendations) {
        $response->assertSeeText('Menu docente');
    } else {
        $response->assertDontSeeText('Menu docente');
    }

    if ($likes) {
        $response->assertSee(route('teacher.activities'));
    } else {
        $response->assertDontSee(route('teacher.activities'));
    }

    if ($recommendations) {
        $response->assertSee(route('teacher.classes'));
    } else {
        $response->assertDontSee(route('teacher.classes'));
    }
})->with([
    'neither' => [false, false],
    'likes only' => [true, false],
    'recommendations only' => [false, true],
    'both' => [true, true],
]);
