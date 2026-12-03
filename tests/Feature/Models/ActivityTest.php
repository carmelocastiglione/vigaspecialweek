<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\ActivityRepetitionSlot;
use App\Models\Category;
use App\Models\Classroom;
use App\Models\EnrichmentActivity;
use App\Models\RemedialActivity;
use App\Models\ScheduleSlot;
use App\Models\Subject;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;

it('links remedial activities to their base activity and subject', function () {
    $remedialActivity = RemedialActivity::factory()->create();
    $activity = $remedialActivity->activity;

    expect($activity)->toBeInstanceOf(Activity::class);
    expect($activity->activity_type)->toBe(ActivityType::REMEDIAL);
    expect($activity->remedialActivity->is($remedialActivity))->toBeTrue();
    expect($remedialActivity->subject)->toBeInstanceOf(Subject::class);
    expect($remedialActivity->year)->toBeInt();
});

it('links enrichment activities to their base activity and category', function () {
    $enrichmentActivity = EnrichmentActivity::factory()->create();
    $activity = $enrichmentActivity->activity;

    expect($activity)->toBeInstanceOf(Activity::class);
    expect($activity->activity_type)->toBe(ActivityType::ENRICHMENT);
    expect($activity->enrichmentActivity->is($enrichmentActivity))->toBeTrue();
    expect($enrichmentActivity->category)->toBeInstanceOf(Category::class);
    expect($enrichmentActivity->external)->toBeFalse();
});

it('deletes repetitions with their activity and nulls the teacher when the user is deleted', function () {
    $teacher = User::factory()->create();
    $activity = Activity::factory()->create();
    $repetition = ActivityRepetition::factory()->for($activity)->create(['user_id' => $teacher->id, 'repetition' => 1]);

    expect($activity->activityRepetitions)->toHaveCount(1)
        ->and($repetition->user->is($teacher))->toBeTrue();

    $teacher->delete();
    expect($repetition->fresh()->user_id)->toBeNull();

    $activity->delete();
    $this->assertModelMissing($repetition);
});

it('does not allow the same repetition number twice on one activity', function () {
    $activity = Activity::factory()->create();
    ActivityRepetition::factory()->for($activity)->create(['repetition' => 1]);
    ActivityRepetition::factory()->for($activity)->count(2)->create(['repetition' => null]);

    ActivityRepetition::factory()->for($activity)->create(['repetition' => 1]);
})->throws(QueryException::class);

it('assigns students to a repetition once and cleans up when either side is deleted', function () {
    $student = User::factory()->create();
    $otherStudent = User::factory()->create();
    $repetition = ActivityRepetition::factory()->create();

    $repetition->students()->attach([$student->id, $otherStudent->id]);
    expect($repetition->students)->toHaveCount(2)
        ->and($student->assignedRepetitions->first()->is($repetition))->toBeTrue();

    expect(fn () => $repetition->students()->attach($student->id))->toThrow(QueryException::class);

    $student->delete();
    expect($repetition->students()->count())->toBe(1);

    $repetition->delete();
    $this->assertDatabaseCount('activity_repetition_student', 0);
});

it('plans a repetition in a slot with optional classroom and teacher', function () {
    $teacher = User::factory()->create();
    $repetition = ActivityRepetition::factory()->create(['user_id' => $teacher->id]);
    $slot = ScheduleSlot::factory()->create();
    $classroom = Classroom::create(['description' => 'Aula 1']);

    $planned = ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $repetition->id,
        'schedule_slot_id' => $slot->id,
    ]);

    expect($planned->classroom_id)->toBeNull()
        ->and($planned->effectiveTeacher()->is($teacher))->toBeTrue();

    $otherTeacher = User::factory()->create();
    $planned->update(['classroom_id' => $classroom->id, 'user_id' => $otherTeacher->id]);
    expect($planned->fresh()->effectiveTeacher()->is($otherTeacher))->toBeTrue();

    $classroom->delete();
    expect($planned->fresh()->classroom_id)->toBeNull();

    $repetition->delete();
    $this->assertModelMissing($planned);
});

it('records the lesson topic and when the slot register was closed', function () {
    $planned = ActivityRepetitionSlot::factory()->create();
    expect($planned->topic)->toBeNull()->and($planned->registered_at)->toBeNull();

    $planned->update(['topic' => 'Equazioni di secondo grado', 'registered_at' => now()]);

    expect($planned->fresh()->topic)->toBe('Equazioni di secondo grado')
        ->and($planned->fresh()->registered_at)->toBeInstanceOf(CarbonInterface::class);
});

it('allows the same classroom in one slot for different repetitions but not the same repetition twice', function () {
    $slot = ScheduleSlot::factory()->create();
    $classroom = Classroom::create(['description' => 'Palestra']);
    $first = ActivityRepetitionSlot::factory()->create(['schedule_slot_id' => $slot->id, 'classroom_id' => $classroom->id]);

    ActivityRepetitionSlot::factory()->create(['schedule_slot_id' => $slot->id, 'classroom_id' => $classroom->id]);
    expect($classroom->repetitionSlots()->where('schedule_slot_id', $slot->id)->count())->toBe(2);

    expect(fn () => ActivityRepetitionSlot::factory()->create([
        'activity_repetition_id' => $first->activity_repetition_id,
        'schedule_slot_id' => $slot->id,
    ]))->toThrow(QueryException::class);
});

it('does not allow deleting a slot that is planned at database level', function () {
    $planned = ActivityRepetitionSlot::factory()->create();

    expect(fn () => $planned->scheduleSlot->delete())->toThrow(QueryException::class);
});

it('resolves the primary and secondary users separately', function () {
    $user = User::factory()->create();
    $secondaryUser = User::factory()->create();
    $activity = Activity::factory()->create([
        'user_id' => $user->id,
        'secondary_user_id' => $secondaryUser->id,
    ]);

    expect($activity->user->is($user))->toBeTrue();
    expect($activity->secondaryUser->is($secondaryUser))->toBeTrue();
});
