<?php

use App\Models\Activity;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;

function csvLines(string $content): array
{
    return explode("\n", trim(str_replace("\r", '', ltrim($content, "\xEF\xBB\xBF"))));
}

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('exports activity likes using internal ids and skips rows without them', function () {
    $activity = Activity::factory()->create(['internal_id' => 'C1']);
    $activityWithoutId = Activity::factory()->create(['internal_id' => null]);
    $student = StudentProfile::factory()->create(['internal_id' => 'S1']);
    $studentWithoutId = StudentProfile::factory()->create(['internal_id' => null]);

    foreach ([[$activity, $student], [$activityWithoutId, $student], [$activity, $studentWithoutId]] as [$like, $profile]) {
        DB::table('activity_likes')->insert(['activity_id' => $like->id, 'user_id' => $profile->user_id]);
    }

    $response = $this->actingAs($this->admin)->get(route('exports.download', 'likes'));

    $response->assertOk();
    expect($response->streamedContent())->toStartWith("\xEF\xBB\xBF");
    expect(csvLines($response->streamedContent()))->toBe(['id_corso;id_alunno', 'C1;S1']);
});

it('exports recovery recommendations using internal ids', function () {
    $teacher = TeacherProfile::factory()->create(['internal_id' => 'D1']);
    $class = SchoolClass::factory()->create(['internal_id' => '1A']);
    $subject = Subject::factory()->create(['internal_id' => 'M1']);
    $student = StudentProfile::factory()->create(['internal_id' => 'S1']);
    $studentWithoutId = StudentProfile::factory()->create(['internal_id' => null]);

    $assignment = new TeachingAssignment(['school_class_id' => $class->id, 'subject_id' => $subject->id]);
    $assignment->teacher_profile_id = $teacher->id;
    $assignment->save();
    $assignment->recommendedStudents()->attach([$student->id, $studentWithoutId->id]);

    $response = $this->actingAs($this->admin)->get(route('exports.download', 'recovery-recommendations'));

    expect(csvLines($response->streamedContent()))->toBe(['id_docente;id_classe;id_materia;id_alunno', 'D1;1A;M1;S1']);
});

it('shows exportable and skipped counts on the exports page', function () {
    $student = StudentProfile::factory()->create(['internal_id' => null]);
    DB::table('activity_likes')->insert(['activity_id' => Activity::factory()->create(['internal_id' => 'C1'])->id, 'user_id' => $student->user_id]);

    $this->actingAs($this->admin)->get(route('exports.index'))
        ->assertOk()
        ->assertSee('Like alle attività')
        ->assertSee('1 riga esclusa');
});

it('forbids non admins and unknown export types', function () {
    $this->actingAs(User::factory()->create())->get(route('exports.download', 'likes'))->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/exports/unknown')->assertNotFound();
});
