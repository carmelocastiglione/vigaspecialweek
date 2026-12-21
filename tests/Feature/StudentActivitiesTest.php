<?php

use App\Enums\ActivityType;
use App\Enums\ClassroomType;
use App\Enums\Track;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\Category;
use App\Models\EnrichmentActivity;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    app(SettingsService::class)->set(SettingsService::LIKES_PUBLISHED, true);
});

it('allows guests and non-students to browse enrichment activities and their details without favorites', function (?string $role) {
    if ($role !== null) {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);
    }

    $activity = Activity::factory()->create([
        'title' => 'Attività pubblica',
        'description' => 'Descrizione pubblica',
        'track_group' => TrackGroup::TRIENNIO,
    ]);
    $remedial = Activity::factory()->create(['title' => 'Rinforzo riservato', 'activity_type' => ActivityType::REMEDIAL]);

    $this->get(route('public.activities'))
        ->assertOk()
        ->assertSee('Attività pubblica')
        ->assertDontSee('Rinforzo riservato')
        ->assertSee(route('public.activities.show', $activity))
        ->assertDontSee('Mostra solo le attività che mi piacciono')
        ->assertDontSee('Metti like');
    $this->get(route('public.activities.show', $activity))
        ->assertOk()
        ->assertSee('Descrizione pubblica')
        ->assertDontSee('Aggiungi ai preferiti')
        ->assertSee(route('public.activities'));
    $this->get(route('public.activities.show', $remedial))->assertForbidden();
})->with([null, 'teacher', 'admin']);

it('redirects students from the public catalog to their student pages', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create();

    $this->actingAs($student)->get(route('public.activities'))->assertRedirect(route('student.activities'));
    $this->get(route('public.activities.show', $activity))->assertRedirect(route('student.activities.show', $activity));
    $this->get(route('student.activities'))->assertOk()->assertSee(route('student.activities.show', $activity));
});

it('rejects favorite actions and the favorites filter for guests and non-students', function (?string $role) {
    if ($role !== null) {
        $user = User::factory()->create();
        $user->assignRole($role);
        Livewire::actingAs($user);
    }
    $activity = Activity::factory()->create();

    Livewire::test('pages::student.activities')->set('showLikedOnly', true)->assertForbidden();
    Livewire::test('pages::student.activities')->call('unlike', $activity)->assertForbidden();
    Livewire::test('pages::student.activity-details', ['activity' => $activity])->call('like')->assertForbidden();
    Livewire::test('activity-like-button', ['activity' => $activity, 'likedByCurrentUser' => false])->call('like')->assertForbidden();
    $this->assertDatabaseCount('activity_likes', 0);
})->with([null, 'teacher', 'admin']);

it('blocks public catalog pages and stale public requests when likes are unpublished', function () {
    $activity = Activity::factory()->create();
    $page = Livewire::test('pages::student.activities');
    $details = Livewire::test('pages::student.activity-details', ['activity' => $activity]);

    app(SettingsService::class)->set(SettingsService::LIKES_PUBLISHED, false);

    $this->get(route('public.activities'))->assertForbidden();
    $this->get(route('public.activities.show', $activity))->assertForbidden();
    $page->set('search', 'test')->assertForbidden();
    $details->call('like')->assertForbidden();
});

it('rejects favorite actions after the student role is revoked', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create();
    $page = Livewire::actingAs($student)->test('pages::student.activity-details', ['activity' => $activity]);

    $student->removeRole('student');
    $student->unsetRelation('roles');

    $page->call('like')->assertForbidden();
    $this->assertDatabaseCount('activity_likes', 0);
});

it('filters the public catalog without requiring a student profile', function () {
    Activity::factory()->create(['title' => 'Biennio artistico', 'track_group' => TrackGroup::BIENNIO]);
    Activity::factory()->create(['title' => 'Triennio scientifico', 'track_group' => TrackGroup::TRIENNIO]);

    Livewire::test('pages::student.activities')
        ->set('beneficiaries', TrackGroup::TRIENNIO->value)
        ->assertSee('Triennio scientifico')
        ->assertDontSee('Biennio artistico')
        ->set('search', 'inesistente')
        ->assertDontSee('Triennio scientifico');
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

it('filters enrichment activities by title and restores the list when search is cleared', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    Activity::factory()->create(['title' => 'Laboratorio creativo', 'activity_type' => ActivityType::ENRICHMENT]);
    Activity::factory()->create(['title' => 'Corso di musica 0', 'description' => 'Laboratorio', 'activity_type' => ActivityType::ENRICHMENT]);
    Activity::factory()->create(['title' => 'Laboratorio di rinforzo', 'activity_type' => ActivityType::REMEDIAL]);

    Livewire::actingAs($student)->test('pages::student.activities')
        ->set('search', 'CREATIVO')
        ->assertSee('Laboratorio creativo')
        ->assertDontSee('Corso di musica 0')
        ->assertDontSee('Laboratorio di rinforzo')
        ->set('search', '0')
        ->assertSee('Corso di musica 0')
        ->assertDontSee('Laboratorio creativo')
        ->set('search', '')
        ->assertSee('Laboratorio creativo')
        ->assertSee('Corso di musica 0')
        ->assertDontSee('Laboratorio di rinforzo');
});

it('returns to the first page when the activity search changes', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    Activity::factory()->count(16)->create(['title' => 'Altra attività', 'activity_type' => ActivityType::ENRICHMENT]);
    Activity::factory()->create(['title' => 'Laboratorio unico', 'activity_type' => ActivityType::ENRICHMENT]);

    Livewire::actingAs($student)->test('pages::student.activities')
        ->call('setPage', 2)
        ->set('search', 'unico')
        ->assertSee('Laboratorio unico')
        ->assertDontSee('Altra attività');
});

it('filters beneficiaries exactly while tutti includes every group and missing values', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    Activity::factory()->create(['title' => 'Attività primo biennio', 'track_group' => TrackGroup::BIENNIO]);
    Activity::factory()->create(['title' => 'Attività secondo triennio', 'track_group' => TrackGroup::TRIENNIO]);
    Activity::factory()->create(['title' => 'Attività tutti i gruppi', 'track_group' => TrackGroup::TUTTI]);
    Activity::factory()->create(['title' => 'Attività gruppo assente', 'track_group' => null]);

    Livewire::actingAs($student)->test('pages::student.activities')
        ->assertSee('Attività primo biennio')
        ->assertSee('Attività secondo triennio')
        ->assertSee('Attività tutti i gruppi')
        ->assertSee('Attività gruppo assente')
        ->set('beneficiaries', TrackGroup::BIENNIO->value)
        ->assertSee('Attività primo biennio')
        ->assertDontSee('Attività secondo triennio')
        ->assertDontSee('Attività tutti i gruppi')
        ->assertDontSee('Attività gruppo assente')
        ->set('beneficiaries', TrackGroup::TRIENNIO->value)
        ->assertDontSee('Attività primo biennio')
        ->assertSee('Attività secondo triennio')
        ->assertDontSee('Attività tutti i gruppi')
        ->assertDontSee('Attività gruppo assente')
        ->set('beneficiaries', TrackGroup::TUTTI->value)
        ->assertSee('Attività primo biennio')
        ->assertSee('Attività secondo triennio')
        ->assertSee('Attività tutti i gruppi')
        ->assertSee('Attività gruppo assente');
});

it('combines search, beneficiaries, category and either teacher assignment', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $teacher = User::factory()->create(['name' => 'Giulia', 'surname' => 'Verdi']);
    $otherTeacher = User::factory()->create();
    $category = Category::factory()->create(['description' => 'Scienze']);
    $otherCategory = Category::factory()->create(['description' => 'Musica']);
    $activities = [
        ['Laboratorio principale', TrackGroup::BIENNIO, $category->id, $teacher->id, null, ActivityType::ENRICHMENT],
        ['Laboratorio secondario', TrackGroup::BIENNIO, $category->id, null, $teacher->id, ActivityType::ENRICHMENT],
        ['Laboratorio altra categoria', TrackGroup::BIENNIO, $otherCategory->id, $teacher->id, null, ActivityType::ENRICHMENT],
        ['Laboratorio altro gruppo', TrackGroup::TRIENNIO, $category->id, $teacher->id, null, ActivityType::ENRICHMENT],
        ['Laboratorio altro docente', TrackGroup::BIENNIO, $category->id, $otherTeacher->id, null, ActivityType::ENRICHMENT],
        ['Corso titolo diverso', TrackGroup::BIENNIO, $category->id, $teacher->id, null, ActivityType::ENRICHMENT],
        ['Laboratorio rinforzo', TrackGroup::BIENNIO, null, null, $teacher->id, ActivityType::REMEDIAL],
    ];

    foreach ($activities as [$title, $group, $categoryId, $userId, $secondaryUserId, $type]) {
        $activity = Activity::factory()->create([
            'title' => $title,
            'track_group' => $group,
            'user_id' => $userId,
            'secondary_user_id' => $secondaryUserId,
            'activity_type' => $type,
        ]);
        if ($type === ActivityType::ENRICHMENT) {
            EnrichmentActivity::factory()->create(['activity_id' => $activity->id, 'category_id' => $categoryId]);
        }
    }

    Livewire::actingAs($student)->test('pages::student.activities')
        ->assertSee('Verdi Giulia')
        ->set('search', 'laboratorio')
        ->set('beneficiaries', TrackGroup::BIENNIO->value)
        ->set('categoryId', (string) $category->id)
        ->set('teacherId', (string) $teacher->id)
        ->assertSee('Laboratorio principale')
        ->assertSee('Laboratorio secondario')
        ->assertDontSee('Laboratorio altra categoria')
        ->assertDontSee('Laboratorio altro gruppo')
        ->assertDontSee('Laboratorio altro docente')
        ->assertDontSee('Corso titolo diverso')
        ->assertDontSee('Laboratorio rinforzo');
});

it('returns to the first page when a filter changes', function (string $filter) {
    $student = User::factory()->create();
    $student->assignRole('student');
    $teacher = User::factory()->create(['name' => 'Secondario', 'surname' => 'Docente']);
    $category = Category::factory()->create();
    Activity::factory()->count(16)->create(['title' => 'Altra attività']);
    $activity = Activity::factory()->create([
        'title' => 'Risultato unico',
        'track_group' => TrackGroup::BIENNIO,
        'secondary_user_id' => $teacher->id,
    ]);
    EnrichmentActivity::factory()->create(['activity_id' => $activity->id, 'category_id' => $category->id]);
    $values = [
        'beneficiaries' => TrackGroup::BIENNIO->value,
        'categoryId' => (string) $category->id,
        'teacherId' => (string) $teacher->id,
    ];

    Livewire::actingAs($student)->test('pages::student.activities')
        ->assertSee('Docente Secondario')
        ->call('setPage', 2)
        ->set($filter, $values[$filter])
        ->assertSee('Risultato unico')
        ->assertDontSee('Altra attività');
})->with(['beneficiaries', 'categoryId', 'teacherId']);

it('shows only the current student likes alongside the other filters', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $otherStudent = User::factory()->create();
    $teacher = User::factory()->create();
    $category = Category::factory()->create();
    $matching = Activity::factory()->create([
        'title' => 'Laboratorio preferito',
        'track_group' => TrackGroup::BIENNIO,
        'secondary_user_id' => $teacher->id,
    ]);
    $otherLike = Activity::factory()->create([
        'title' => 'Laboratorio di altri',
        'track_group' => TrackGroup::BIENNIO,
        'secondary_user_id' => $teacher->id,
    ]);
    $differentTitle = Activity::factory()->create([
        'title' => 'Corso preferito',
        'track_group' => TrackGroup::BIENNIO,
        'secondary_user_id' => $teacher->id,
    ]);
    foreach ([$matching, $otherLike, $differentTitle] as $activity) {
        EnrichmentActivity::factory()->create(['activity_id' => $activity->id, 'category_id' => $category->id]);
    }
    $student->likedActivities()->attach([$matching->id, $differentTitle->id]);
    $otherStudent->likedActivities()->attach($otherLike);

    Livewire::actingAs($student)->test('pages::student.activities')
        ->assertSeeLivewire('activity-like-button')
        ->set('search', 'Laboratorio')
        ->set('beneficiaries', TrackGroup::BIENNIO->value)
        ->set('categoryId', (string) $category->id)
        ->set('teacherId', (string) $teacher->id)
        ->assertSee('Laboratorio preferito')
        ->assertSee('Laboratorio di altri')
        ->set('showLikedOnly', true)
        ->assertDontSeeLivewire('activity-like-button')
        ->assertSee('Laboratorio preferito')
        ->assertDontSee('Laboratorio di altri')
        ->assertDontSee('Corso preferito')
        ->call('unlike', $matching)
        ->assertDontSee('Laboratorio preferito')
        ->assertSee('Nessuna attività disponibile.')
        ->set('showLikedOnly', false)
        ->assertSee('Laboratorio preferito')
        ->assertSee('Laboratorio di altri');
});

it('returns to the first page when filtering liked activities', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    Activity::factory()->count(16)->create(['title' => 'Altra attività']);
    $liked = Activity::factory()->create(['title' => 'Preferita unica']);
    $student->likedActivities()->attach($liked);

    Livewire::actingAs($student)->test('pages::student.activities')
        ->call('setPage', 2)
        ->set('showLikedOnly', true)
        ->assertSee('Preferita unica')
        ->assertDontSee('Altra attività');
});

it('shows activity categories instead of types and handles missing categories', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['title' => 'Attività con categoria']);
    $category = Category::factory()->create(['description' => 'Arte e musica']);
    EnrichmentActivity::factory()->create(['activity_id' => $activity->id, 'category_id' => $category->id]);
    $uncategorized = Activity::factory()->create(['title' => 'Attività senza categoria']);
    EnrichmentActivity::factory()->create(['activity_id' => $uncategorized->id, 'category_id' => null]);
    Activity::factory()->create(['title' => 'Attività senza dettagli']);

    $this->actingAs($student)->get(route('student.activities'))
        ->assertOk()
        ->assertSee('Arte e musica')
        ->assertSee('Attività senza categoria')
        ->assertSee('Attività senza dettagli')
        ->assertDontSee('Potenziamento');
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

it('shows all available enrichment activity details', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $teacher = User::factory()->create(['name' => 'Giulia', 'surname' => 'Verdi']);
    $secondaryTeacher = User::factory()->create(['name' => 'Marco', 'surname' => 'Rossi']);
    $category = Category::factory()->create(['description' => 'Arte e musica']);
    $activity = Activity::factory()->create([
        'title' => 'Laboratorio creativo',
        'description' => 'Una descrizione',
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
        'classroom_type' => ClassroomType::BIBLIOTECA,
        'max_students' => 17,
        'duration' => 3,
        'track' => Track::INFORMATICA,
        'track_group' => TrackGroup::TRIENNIO,
        'note' => 'Materiale necessario',
    ]);
    EnrichmentActivity::factory()->create([
        'activity_id' => $activity->id,
        'category_id' => $category->id,
        'external' => true,
    ]);

    $this->actingAs($student)->get(route('student.activities.show', $activity))
        ->assertSeeInOrder([
            'Arte e musica', 'Laboratorio creativo', 'Una descrizione', 'Docenti', 'Giulia Verdi', 'Marco Rossi',
            'Tipo di aula', 'Biblioteca', 'Numero massimo di studenti', '17', 'Durata', '3 ore',
            'Indirizzo', 'Informatica', 'Beneficiari', 'Triennio', 'Attività esterna', 'Sì',
            'Note', 'Materiale necessario',
        ])
        ->assertDontSee('Potenziamento');
});

it('handles unspecified details without treating them as false', function (bool $hasEnrichment, ?bool $external, string $expectedExternal) {
    $student = User::factory()->create();
    $student->assignRole('student');
    $secondaryTeacher = User::factory()->create(['name' => 'Marco', 'surname' => 'Rossi']);
    $activity = Activity::factory()->create([
        'title' => 'Laboratorio essenziale',
        'secondary_user_id' => $secondaryTeacher->id,
        'duration' => 1,
        'track' => null,
        'track_group' => null,
        'note' => null,
    ]);
    if ($hasEnrichment) {
        EnrichmentActivity::factory()->create([
            'activity_id' => $activity->id,
            'category_id' => null,
            'external' => $external,
        ]);
    }

    $this->actingAs($student)->get(route('student.activities.show', $activity))
        ->assertSeeInOrder([
            'Laboratorio essenziale', 'Docenti', 'Marco Rossi', 'Durata', '1 ora',
            'Indirizzo', 'Non specificato', 'Beneficiari', 'Non specificati',
            'Attività esterna', $expectedExternal, 'Note', 'Nessuna nota disponibile.',
        ])
        ->assertDontSee('Potenziamento');
})->with([
    'missing enrichment' => [false, null, 'Non specificato'],
    'unspecified external status' => [true, null, 'Non specificato'],
    'internal activity' => [true, false, 'No'],
]);

it('escapes user-provided activity details', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $teacher = User::factory()->create(['name' => '<script>teacher</script>']);
    $category = Category::factory()->create(['description' => '<script>category</script>']);
    $activity = Activity::factory()->create([
        'user_id' => $teacher->id,
        'note' => '<script>note</script>',
    ]);
    EnrichmentActivity::factory()->create(['activity_id' => $activity->id, 'category_id' => $category->id]);

    $response = $this->actingAs($student)->get(route('student.activities.show', $activity));

    foreach (['<script>teacher</script>', '<script>category</script>', '<script>note</script>'] as $value) {
        $response->assertSee($value)->assertDontSee($value, false);
    }
});

it('forbids students from viewing remedial activity details', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);

    $this->actingAs($student)->get(route('student.activities.show', $activity))
        ->assertForbidden();
});

it('adds and removes the current student favorite from activity details', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $otherStudent = User::factory()->create();
    $activity = Activity::factory()->create();
    $otherStudent->likedActivities()->attach($activity);

    $component = Livewire::actingAs($student)->test('pages::student.activity-details', ['activity' => $activity])
        ->assertSee('Aggiungi ai preferiti')
        ->assertDontSee('Rimuovi dai preferiti')
        ->call('like')
        ->assertSee('Rimuovi dai preferiti')
        ->call('like');

    expect($activity->likedByUsers()->count())->toBe(2);
    $this->assertDatabaseHas('activity_likes', ['activity_id' => $activity->id, 'user_id' => $student->id]);
    $this->actingAs($student)->get(route('dashboard'))->assertSee($activity->title);

    $component->call('unlike')
        ->assertSee('Aggiungi ai preferiti')
        ->assertDontSee('Rimuovi dai preferiti');

    $this->assertDatabaseMissing('activity_likes', ['activity_id' => $activity->id, 'user_id' => $student->id]);
    $this->assertDatabaseHas('activity_likes', ['activity_id' => $activity->id, 'user_id' => $otherStudent->id]);
});

it('shows the remove button for an existing favorite', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create();
    $student->likedActivities()->attach($activity);

    Livewire::actingAs($student)->test('pages::student.activity-details', ['activity' => $activity])
        ->assertSee('Rimuovi dai preferiti')
        ->assertDontSee('Aggiungi ai preferiti');
});

it('refuses favorite changes when the activity is no longer available to students', function (string $action) {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create();
    $student->likedActivities()->attach($activity);
    $component = Livewire::actingAs($student)->test('pages::student.activity-details', ['activity' => $activity]);
    $activity->update(['activity_type' => ActivityType::REMEDIAL]);

    $component->call($action)->assertForbidden();

    $this->assertDatabaseHas('activity_likes', ['activity_id' => $activity->id, 'user_id' => $student->id]);
})->with(['like', 'unlike']);

it('allows students to like enrichment activities', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);

    $component = Livewire::actingAs($student)->test('activity-like-button', [
        'activity' => $activity,
        'likedByCurrentUser' => false,
    ])
        ->assertSee('aria-pressed="false"', false)
        ->call('like')
        ->assertSet('likedByCurrentUser', true)
        ->assertSee('aria-pressed="true"', false);

    $this->assertDatabaseHas('activity_likes', [
        'activity_id' => $activity->id,
        'user_id' => $student->id,
    ]);

    $component->call('unlike')
        ->assertSet('likedByCurrentUser', false)
        ->assertSee('aria-pressed="false"', false);

    $this->assertDatabaseMissing('activity_likes', [
        'activity_id' => $activity->id,
        'user_id' => $student->id,
    ]);
});

it('forbids students from liking remedial activities', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);

    Livewire::actingAs($student)->test('activity-like-button', [
        'activity' => $activity,
        'likedByCurrentUser' => false,
    ])
        ->call('like')
        ->assertForbidden();

    $this->assertDatabaseMissing('activity_likes', [
        'activity_id' => $activity->id,
        'user_id' => $student->id,
    ]);
});

it('forbids teachers from liking enrichment activities through the card button', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);

    Livewire::actingAs($teacher)->test('activity-like-button', [
        'activity' => $activity,
        'likedByCurrentUser' => false,
    ])
        ->call('like')
        ->assertForbidden();

    $this->assertDatabaseMissing('activity_likes', [
        'activity_id' => $activity->id,
        'user_id' => $teacher->id,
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

it('shows teacher names, the external label and a truncated description on activity cards', function () {
    $student = User::factory()->create();
    $student->assignRole('student');
    $teacher = User::factory()->create(['name' => 'Anna', 'surname' => 'Verdi']);
    $secondary = User::factory()->create(['name' => 'Luca', 'surname' => 'Neri']);

    $internal = Activity::factory()->create([
        'title' => 'Interna',
        'description' => str_repeat('a', 200),
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondary->id,
        'activity_type' => ActivityType::ENRICHMENT,
    ]);
    EnrichmentActivity::create(['activity_id' => $internal->id, 'external' => false]);

    $external = Activity::factory()->create([
        'title' => 'Esterna',
        'user_id' => User::factory()->create(['name' => 'Paolo', 'surname' => 'Gialli'])->id,
        'activity_type' => ActivityType::ENRICHMENT,
    ]);
    EnrichmentActivity::create(['activity_id' => $external->id, 'external' => true]);

    $this->actingAs($student)->get(route('student.activities'))
        ->assertSee('Anna Verdi')
        ->assertSee('Luca Neri')
        ->assertSee('Esterno')
        ->assertDontSee('Paolo Gialli')
        ->assertSee(str_repeat('a', 150).' [...]', false)
        ->assertDontSee(str_repeat('a', 151), false);
});

it('limits activities and beneficiary options to the group of the student year', function (int $year, string $visible, string $hidden, string $hiddenLabel) {
    $profile = StudentProfile::factory()->create(['school_class_id' => SchoolClass::factory()->create(['year' => $year])->id]);
    $profile->user->assignRole('student');

    foreach ([
        'Attivit� senza gruppo' => null,
        'Attivit� tutti' => TrackGroup::TUTTI,
        'Attivit� biennio' => TrackGroup::BIENNIO,
        'Attivit� triennio' => TrackGroup::TRIENNIO,
    ] as $title => $group) {
        Activity::factory()->create(['title' => $title, 'track_group' => $group, 'activity_type' => ActivityType::ENRICHMENT]);
    }

    Livewire::actingAs($profile->user)->test('pages::student.activities')
        ->assertSee('Attivit� senza gruppo')
        ->assertSee('Attivit� tutti')
        ->assertSee($visible)
        ->assertDontSee($hidden)
        ->assertDontSeeHtml('value="'.strtolower($hiddenLabel).'"')
        ->set('beneficiaries', strtolower($hiddenLabel))
        ->assertDontSee($hidden);
})->with([
    'first year' => [1, 'Attivit� biennio', 'Attivit� triennio', 'Triennio'],
    'second year' => [2, 'Attivit� biennio', 'Attivit� triennio', 'Triennio'],
    'third year' => [3, 'Attivit� triennio', 'Attivit� biennio', 'Biennio'],
    'fifth year' => [5, 'Attivit� triennio', 'Attivit� biennio', 'Biennio'],
]);

it('denies viewing and liking activities of the other year group', function () {
    $profile = StudentProfile::factory()->create(['school_class_id' => SchoolClass::factory()->create(['year' => 1])->id]);
    $profile->user->assignRole('student');

    $triennio = Activity::factory()->create(['track_group' => TrackGroup::TRIENNIO, 'activity_type' => ActivityType::ENRICHMENT]);
    $biennio = Activity::factory()->create(['track_group' => TrackGroup::BIENNIO, 'activity_type' => ActivityType::ENRICHMENT]);

    $this->actingAs($profile->user)->get(route('student.activities.show', $triennio))->assertForbidden();
    $this->actingAs($profile->user)->get(route('student.activities.show', $biennio))->assertOk();
    expect(Gate::forUser($profile->user)->allows('likeActivityAsStudent', $triennio))->toBeFalse();
});
