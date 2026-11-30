<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

it('allows students to access enrichment activities only', function (string $role, ActivityType $activityType, bool $canAccess) {
    $user = User::factory()->create();
    $user->assignRole($role);
    $activity = Activity::factory()->create(['activity_type' => $activityType]);

    expect(Gate::forUser($user)->allows('viewStudentActivity', $activity))->toBe($canAccess);
    expect(Gate::forUser($user)->allows('likeActivityAsStudent', $activity))->toBe($canAccess);
})->with([
    'student and enrichment activity' => ['student', ActivityType::ENRICHMENT, true],
    'student and remedial activity' => ['student', ActivityType::REMEDIAL, false],
    'teacher and enrichment activity' => ['teacher', ActivityType::ENRICHMENT, false],
    'administrator and enrichment activity' => ['admin', ActivityType::ENRICHMENT, false],
]);

it('lists only enrichment activities for students', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    Activity::factory()->create(['title' => 'Laboratorio creativo', 'activity_type' => ActivityType::ENRICHMENT]);
    Activity::factory()->create(['title' => 'Recupero di matematica', 'activity_type' => ActivityType::REMEDIAL]);

    $this->actingAs($student)->get(route('student.activities'))
        ->assertSee('Laboratorio creativo')
        ->assertDontSee('Recupero di matematica');
});

it('shows enrichment activity details to students', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create([
        'title' => 'Laboratorio creativo',
        'activity_type' => ActivityType::ENRICHMENT,
    ]);

    $this->actingAs($student)->get(route('student.activities.show', $activity))
        ->assertSee('Laboratorio creativo');
});

it('forbids students from viewing remedial activity details', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);

    $this->actingAs($student)->get(route('student.activities.show', $activity))
        ->assertForbidden();
});

it('allows students to like enrichment activities', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);

    Livewire::actingAs($student)->test('pages::student.activities')
        ->call('like', $activity);

    $this->assertDatabaseHas('activity_likes', [
        'activity_id' => $activity->id,
        'user_id' => $student->id,
    ]);
});

it('forbids students from liking remedial activities', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);

    Livewire::actingAs($student)->test('pages::student.activities')
        ->call('like', $activity)
        ->assertForbidden();

    $this->assertDatabaseMissing('activity_likes', [
        'activity_id' => $activity->id,
        'user_id' => $student->id,
    ]);
});

it('forbids students from removing likes from remedial activities', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $student->likedActivities()->attach($activity);

    Livewire::actingAs($student)->test('pages::student.activities')
        ->call('unlike', $activity)
        ->assertForbidden();

    $this->assertDatabaseHas('activity_likes', [
        'activity_id' => $activity->id,
        'user_id' => $student->id,
    ]);
});
