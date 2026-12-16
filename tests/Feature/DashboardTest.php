<?php

use App\Enums\ActivityType;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\Deadline;
use App\Models\Department;
use App\Models\RemedialActivity;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    app(SettingsService::class)->set(SettingsService::LIKES_PUBLISHED, true);
    app(SettingsService::class)->set(SettingsService::RECOMMENDATIONS_PUBLISHED, true);
});

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

it('shows upcoming deadlines in order and includes today but not past dates', function () {
    $this->travelTo(now()->setDate(2026, 11, 19)->setTime(12, 0));
    Deadline::factory()->create(['title' => 'Evento passato', 'date' => '2026-11-18']);
    Deadline::factory()->create(['title' => 'Prossimo evento', 'date' => '2026-11-21']);
    Deadline::factory()->create(['title' => 'Evento di oggi', 'date' => '2026-11-19']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertSeeInOrder(['Evento di oggi', 'Oggi', 'Prossimo evento', 'Tra 2 giorni'])
        ->assertDontSee('Evento passato');
});

it('shows administrators meaningful completeness and interest metrics', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $teacher = TeacherProfile::factory()->create();
    $teacher->user->assignRole('teacher');
    $teacherWithoutProfile = User::factory()->create();
    $teacherWithoutProfile->assignRole('teacher');
    $student = StudentProfile::factory()->create();
    $student->user->assignRole('student');
    $schoolClass = SchoolClass::factory()->create();
    $subject = Subject::factory()->create();
    $teacher->teachingAssignments()->create(['school_class_id' => $schoolClass->id, 'subject_id' => $subject->id]);
    $popular = Activity::factory()->create(['title' => 'Attività apprezzata']);
    $popular->likedByUsers()->attach($student->user);
    Activity::factory()->create(['title' => 'Attività senza like']);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSee('Dati da completare')
        ->assertSee('Interesse per le attività')
        ->assertSee('Like ricevuti e attività senza like')
        ->assertSee('Attività senza like')
        ->assertSeeInOrder(['Interesse per le attività', 'Segnalazioni di rinforzo'])
        ->assertSee('Studenti segnalati assegnati a un corso')
        ->assertDontSee('Preferenze e segnalazioni in sintesi')
        ->assertSee('Attività apprezzata')
        ->assertViewHas('teachersWithoutProfiles', 1)
        ->assertViewHas('teachersWithoutAssignments', 1)
        ->assertViewHas('classesWithoutStudents', 1)
        ->assertViewHas('activitiesWithoutLikes', 1)
        ->assertViewHas('likesCount', 1)
        ->assertViewHas('assignedRecommendationsCount', 0)
        ->assertViewHas('topActivities', fn ($activities) => $activities->count() === 1 && $activities->first()->id === $popular->id);
});

it('counts assigned recommendations per report and requires a course for each reported subject', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create(['year' => 3]);
    $firstSubject = Subject::factory()->create();
    $secondSubject = Subject::factory()->create();
    $firstAssignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $firstSubject->id,
    ]);
    $secondAssignment = TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => $secondSubject->id,
    ]);
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $unassignedStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $firstAssignment->recommendedStudents()->attach([$student->id, $unassignedStudent->id]);
    $secondAssignment->recommendedStudents()->attach($student->id);

    $firstActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $firstActivity->id,
        'subject_id' => $firstSubject->id,
        'year' => 3,
    ]);
    $firstRepetition = ActivityRepetition::factory()->create(['activity_id' => $firstActivity->id]);
    $firstRepetition->students()->attach($student->user_id);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertViewHas('recommendationsCount', 3)
        ->assertViewHas('assignedRecommendationsCount', 1);

    $secondActivity = Activity::factory()->create([
        'activity_type' => ActivityType::REMEDIAL,
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    RemedialActivity::factory()->create([
        'activity_id' => $secondActivity->id,
        'subject_id' => $secondSubject->id,
        'year' => 3,
    ]);
    $secondRepetition = ActivityRepetition::factory()->create(['activity_id' => $secondActivity->id]);
    $secondRepetition->students()->attach($student->user_id);

    $this->actingAs($admin->fresh())->get(route('dashboard'))
        ->assertViewHas('recommendationsCount', 3)
        ->assertViewHas('assignedRecommendationsCount', 2);
});

it('shows recent login counts and accounts without recorded logins by role', function () {
    $this->travelTo(now()->setDate(2026, 12, 5)->setTime(15, 0));
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create(['last_login_at' => now()->subMinute()]);
    $admin->assignRole('admin');

    $studentRecent = User::factory()->create(['last_login_at' => now()->subMinutes(4)]);
    $studentRecent->assignRole('student');
    $studentToday = User::factory()->create(['last_login_at' => now()->subHours(6)]);
    $studentToday->assignRole('student');
    $studentThisWeek = User::factory()->create(['last_login_at' => now()->subDays(6)]);
    $studentThisWeek->assignRole('student');
    $studentOlder = User::factory()->create(['last_login_at' => now()->subDays(8)]);
    $studentOlder->assignRole('student');
    $studentNever = User::factory()->create(['last_login_at' => null]);
    $studentNever->assignRole('student');

    $teacherThisWeek = User::factory()->create(['last_login_at' => now()->subDays(2)]);
    $teacherThisWeek->assignRole('teacher');
    $teacherNever = User::factory()->create(['last_login_at' => null]);
    $teacherNever->assignRole('teacher');

    $multiRole = User::factory()->create(['last_login_at' => now()->subMinutes(2)]);
    $multiRole->assignRole('student', 'teacher');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSee('Attività degli utenti')
        ->assertSeeHtml("Mai effettuato l'accesso")
        ->assertViewHas('userActivityByRole', function ($roles) {
            $students = $roles->firstWhere('name', 'student');
            $teachers = $roles->firstWhere('name', 'teacher');
            $administrators = $roles->firstWhere('name', 'admin');

            return $students->active_last_five_minutes_count === 2
                && $students->active_today_count === 3
                && $students->active_last_seven_days_count === 4
                && $students->never_logged_in_count === 1
                && $teachers->active_last_five_minutes_count === 1
                && $teachers->active_today_count === 1
                && $teachers->active_last_seven_days_count === 2
                && $teachers->never_logged_in_count === 1
                && $administrators->active_last_five_minutes_count === 1
                && $administrators->never_logged_in_count === 0;
        });
});

it('does not expose assignment indicators to an admin without assignment access', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Role::findByName('admin')->revokePermissionTo('assignments.view');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertDontSee('Docenti senza assegnazioni')
        ->assertViewHas('teachersWithoutAssignments', null);
});

it('lists empty teaching assignments among empty archives', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSee('Assegnazioni docente-classe-materia')
        ->assertViewHas('missingTables', fn ($tables) => $tables->contains('Assegnazioni docente-classe-materia'));

    TeacherProfile::factory()->create()->teachingAssignments()->create([
        'school_class_id' => SchoolClass::factory()->create()->id,
        'subject_id' => Subject::factory()->create()->id,
    ]);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertViewHas('missingTables', fn ($tables) => ! $tables->contains('Assegnazioni docente-classe-materia'));

    Role::findByName('admin')->revokePermissionTo('assignments.view');
    TeachingAssignment::query()->delete();

    $this->actingAs($admin->fresh())->get(route('dashboard'))
        ->assertViewHas('missingTables', fn ($tables) => ! $tables->contains('Assegnazioni docente-classe-materia'));
});

it('lists empty activity archives independently', function (ActivityType $firstType, string $firstLabel, ActivityType $secondType, string $secondLabel) {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSee($firstLabel)->assertSee($secondLabel)
        ->assertViewHas('missingTables', fn ($tables) => $tables->contains($firstLabel) && $tables->contains($secondLabel));

    Activity::factory()->create(['activity_type' => $firstType]);
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertViewHas('missingTables', fn ($tables) => ! $tables->contains($firstLabel) && $tables->contains($secondLabel));

    Activity::factory()->create(['activity_type' => $secondType]);
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertViewHas('missingTables', fn ($tables) => ! $tables->contains($firstLabel) && ! $tables->contains($secondLabel));

    $student = User::factory()->create();
    $student->assignRole('student');
    $this->actingAs($student)->get(route('dashboard'))
        ->assertDontSee('Archivi ancora vuoti')
        ->assertViewMissing('missingTables');
})->with([
    [ActivityType::ENRICHMENT, 'Attività di potenziamento', ActivityType::REMEDIAL, 'Attività di rinforzo'],
    [ActivityType::REMEDIAL, 'Attività di rinforzo', ActivityType::ENRICHMENT, 'Attività di potenziamento'],
]);

it('counts student profiles without a class only for administrators', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertViewHas('studentsWithoutClass', 0);

    StudentProfile::factory()->count(2)->create(['school_class_id' => null]);
    $assigned = StudentProfile::factory()->create();
    $assigned->user->assignRole('student');
    $withoutProfile = User::factory()->create();
    $withoutProfile->assignRole('student');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSeeHtml('<span>Studenti senza classe:</span> <strong class="text-lg text-zinc-900 dark:text-white">2</strong>')
        ->assertViewHas('studentsWithoutClass', 2)
        ->assertViewHas('studentsWithoutProfiles', 1);

    $this->actingAs($assigned->user)->get(route('dashboard'))
        ->assertDontSee('Studenti senza classe:')
        ->assertViewMissing('studentsWithoutClass');
});

it('counts classes without coordinators for administrators', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSee('Classi senza coordinatore:')
        ->assertViewHas('classesWithoutCoordinator', 0);

    $coordinated = SchoolClass::factory()->create();
    $uncoordinated = SchoolClass::factory()->create();
    SchoolClass::factory()->create();
    TeacherProfile::factory()->count(2)->create(['coordinator_class_id' => $coordinated->id]);
    $teacher = TeacherProfile::factory()->create(['coordinator_class_id' => null]);
    $teacher->teachingAssignments()->create(['school_class_id' => $uncoordinated->id, 'subject_id' => Subject::factory()->create()->id]);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSeeHtml('<span>Classi senza coordinatore:</span> <strong class="text-lg text-zinc-900 dark:text-white">2</strong>')
        ->assertViewHas('classesWithoutCoordinator', 2);

    $teacher->user->assignRole('teacher');
    $this->actingAs($teacher->user)->get(route('dashboard'))
        ->assertDontSee('Classi senza coordinatore:')
        ->assertViewMissing('classesWithoutCoordinator');
});

it('counts departments without coordinators for administrators', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertViewHas('departmentsWithoutCoordinator', 0);

    $coordinated = Department::factory()->create();
    $uncoordinated = Department::factory()->create();
    Department::factory()->create();
    $teachers = TeacherProfile::factory()->count(2)->create([
        'department_id' => $uncoordinated->id,
        'responsible_department_id' => $coordinated->id,
    ]);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSeeHtml('<span>Dipartimenti senza coordinatore:</span> <strong class="text-lg text-zinc-900 dark:text-white">2</strong>')
        ->assertViewHas('departmentsWithoutCoordinator', 2);

    $teachers[0]->user->assignRole('teacher');
    $this->actingAs($teachers[0]->user)->get(route('dashboard'))
        ->assertDontSee('Dipartimenti senza coordinatore:')
        ->assertViewMissing('departmentsWithoutCoordinator');
});

it('compares likes from the last seven calendar days with the previous seven', function () {
    $this->travelTo(now()->setDate(2026, 11, 19)->setTime(12, 0));
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $activity = Activity::factory()->create();
    foreach (['2026-11-19 10:00:00', '2026-11-13 00:00:00', '2026-11-12 23:59:59', '2026-11-05 23:59:59'] as $date) {
        $activity->likedByUsers()->attach(User::factory()->create(), ['created_at' => $date, 'updated_at' => $date]);
    }

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertViewHas('likesCount', 4)
        ->assertViewHas('likesLastSevenDays', 2)
        ->assertViewHas('likesPreviousSevenDays', 1);
});

it('shows teachers only their own assignments, recommendations and activity likes', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $teacher = TeacherProfile::factory()->create();
    $teacher->user->assignRole('teacher');
    $other = TeacherProfile::factory()->create();
    $schoolClass = SchoolClass::factory()->create(['description' => 'Classe personale']);
    $otherClass = SchoolClass::factory()->create(['description' => 'Classe altrui']);
    $subject = Subject::factory()->create();
    $assignment = $teacher->teachingAssignments()->create(['school_class_id' => $schoolClass->id, 'subject_id' => $subject->id]);
    $other->teachingAssignments()->create(['school_class_id' => $otherClass->id, 'subject_id' => $subject->id]);
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $assignment->recommendedStudents()->attach($student);
    $activity = Activity::factory()->create(['title' => 'Proposta personale', 'user_id' => $teacher->user_id]);
    $activity->likedByUsers()->attach($student->user);
    Activity::factory()->create(['title' => 'Proposta altrui', 'user_id' => $other->user_id]);

    $this->actingAs($teacher->user)->get(route('dashboard'))
        ->assertSee('Classe personale')
        ->assertSee('1 recuperi')
        ->assertSee('Proposta personale')
        ->assertSee('1 like')
        ->assertDontSee('Classe altrui')
        ->assertDontSee('Proposta altrui')
        ->assertDontSee('Dati da completare');
});

it('shows all of a teachers teaching assignments', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $teacher = TeacherProfile::factory()->create();
    $teacher->user->assignRole('teacher');
    $subject = Subject::factory()->create();

    foreach (range(1, 6) as $number) {
        $teacher->teachingAssignments()->create([
            'school_class_id' => SchoolClass::factory()->create(['description' => 'Classe '.$number])->id,
            'subject_id' => $subject->id,
        ]);
    }

    $this->actingAs($teacher->user)->get(route('dashboard'))
        ->assertSeeInOrder(['Classe 1', 'Classe 2', 'Classe 3', 'Classe 4', 'Classe 5', 'Classe 6'])
        ->assertSee('6 assegnazioni totali.')
        ->assertViewHas('assignments', fn ($assignments) => $assignments->count() === 6);
});

it('shows students only their own favorite activities', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create();
    $student->assignRole('student');
    $other = User::factory()->create();
    $favorite = Activity::factory()->create(['title' => 'Preferita personale']);
    $otherFavorite = Activity::factory()->create(['title' => 'Preferita altrui']);
    $student->likedActivities()->attach($favorite);
    $other->likedActivities()->attach($otherFavorite);

    $this->actingAs($student)->get(route('dashboard'))
        ->assertSee('Preferita personale')
        ->assertSee('1 attività con il tuo like')
        ->assertDontSee('Preferita altrui')
        ->assertDontSee('Dati da completare')
        ->assertDontSee('Attività degli utenti')
        ->assertViewMissing('userActivityByRole');
});

it('links favorite activities to their student details when accessible', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create();
    $student->assignRole('student');
    $favorite = Activity::factory()->create(['title' => 'Preferita personale']);
    $unavailable = Activity::factory()->create([
        'title' => 'Preferita non disponibile',
        'activity_type' => ActivityType::REMEDIAL,
    ]);
    $student->likedActivities()->attach([$favorite->id, $unavailable->id]);

    $this->actingAs($student)->get(route('dashboard'))
        ->assertSee('href="'.route('student.activities.show', $favorite).'"', false)
        ->assertSee('Preferita personale')
        ->assertSee('Preferita non disponibile')
        ->assertSee('Dettagli non disponibili')
        ->assertDontSee('href="'.route('student.activities.show', $unavailable).'"', false);

    $this->get(route('student.activities.show', $favorite))
        ->assertSee('Preferita personale');
});

it('limits the favorite preview while retaining the total', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create();
    $student->assignRole('student');
    foreach (range(1, 6) as $number) {
        $student->likedActivities()->attach(Activity::factory()->create(['title' => 'Attività '.$number]));
    }

    $this->actingAs($student)->get(route('dashboard'))
        ->assertSee('6 attività con il tuo like')
        ->assertSee('Prime 5 in ordine alfabetico')
        ->assertSee('Attività 5')
        ->assertDontSee('Attività 6');
});

it('escapes deadline titles in the dashboard', function () {
    $this->travelTo(now()->setDate(2026, 11, 19)->setTime(12, 0));
    Deadline::factory()->create(['title' => '<script>alert(1)</script>', 'date' => '2026-11-20']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertSee('<script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('supports a user with both teacher and student roles', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('teacher', 'student');

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('Nessuna classe assegnata')
        ->assertSee('Non hai ancora messo like a nessuna attività');
});
