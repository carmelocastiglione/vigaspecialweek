<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ActivityRepetition;
use App\Models\Category;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;

function activityAdmin(): User
{
    test()->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

it('shows separate lists and navigation for each type', function () {
    $admin = activityAdmin();
    Activity::factory()->create(['title' => 'Rinforzo matematica', 'activity_type' => ActivityType::REMEDIAL]);
    Activity::factory()->create(['title' => 'Potenziamento musica', 'activity_type' => ActivityType::ENRICHMENT]);

    $this->actingAs($admin)->get(route('remedial-activities.index'))
        ->assertSee('Rinforzo matematica')
        ->assertDontSee('Potenziamento musica')
        ->assertSee(route('enrichment-activities.index'));
    $this->get(route('enrichment-activities.index'))
        ->assertSee('Potenziamento musica')
        ->assertDontSee('Rinforzo matematica');
});

it('shows the primary teacher or an unassigned label in each activity list', function (ActivityType $type, string $prefix) {
    $admin = activityAdmin();
    $teacher = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    $secondaryTeacher = User::factory()->create(['name' => 'Giulia', 'surname' => 'Verdi']);
    Activity::factory()->create([
        'title' => 'Attività assegnata',
        'activity_type' => $type,
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
    ]);
    Activity::factory()->create(['title' => 'Attività non assegnata', 'activity_type' => $type]);

    $this->actingAs($admin)->get(route($prefix.'.index'))
        ->assertSee('Docente')
        ->assertSee('Mario Rossi')
        ->assertDontSee('Giulia Verdi')
        ->assertSee('Non assegnato');
})->with([
    'rinforzo' => [ActivityType::REMEDIAL, 'remedial-activities'],
    'potenziamento' => [ActivityType::ENRICHMENT, 'enrichment-activities'],
]);

it('shows and sorts actual repetition counts instead of internal ids in each activity list', function (ActivityType $type, string $prefix) {
    $admin = activityAdmin();
    $withRepetitions = Activity::factory()->create([
        'title' => 'Attività con ripetizioni', 'activity_type' => $type, 'internal_id' => 'ID-NASCOSTO-A', 'repetitions' => 7,
    ]);
    $withoutRepetitions = Activity::factory()->create([
        'title' => 'Attività senza ripetizioni', 'activity_type' => $type, 'internal_id' => 'ID-NASCOSTO-B', 'repetitions' => 5,
    ]);
    ActivityRepetition::factory()->count(2)->create(['activity_id' => $withRepetitions->id]);

    $response = $this->actingAs($admin)->get(route($prefix.'.index'))
        ->assertOk()->assertSee('Ripetizioni create')->assertDontSee('ID Interno')
        ->assertDontSee('ID-NASCOSTO-A')->assertDontSee('ID-NASCOSTO-B');

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $counts = [];
    foreach ($document->getElementsByTagName('tr') as $row) {
        $key = $row->getAttribute('wire:key');
        if (str_starts_with($key, 'activity-')) {
            $counts[$key] = trim($row->getElementsByTagName('td')->item(1)->textContent);
        }
    }
    expect($counts)->toMatchArray([
        'activity-'.$withRepetitions->id => '2',
        'activity-'.$withoutRepetitions->id => '0',
    ]);

    $component = Livewire::actingAs($admin)->test('pages::activities.index', ['activityType' => $type])
        ->call('sortBy', 'activity_repetitions_count');
    expect($component->viewData('activities')->pluck('id')->all())->toBe([$withoutRepetitions->id, $withRepetitions->id]);
    $component->call('sortBy', 'activity_repetitions_count');
    expect($component->viewData('activities')->pluck('id')->all())->toBe([$withRepetitions->id, $withoutRepetitions->id]);
})->with([
    'rinforzo' => [ActivityType::REMEDIAL, 'remedial-activities'],
    'potenziamento' => [ActivityType::ENRICHMENT, 'enrichment-activities'],
]);

it('searches case insensitively within the selected activity type', function () {
    $admin = activityAdmin();
    Activity::factory()->create(['title' => 'Corso di Matematica', 'activity_type' => ActivityType::REMEDIAL]);
    Activity::factory()->create(['title' => 'Corso di Matematica avanzato', 'activity_type' => ActivityType::ENRICHMENT]);
    Activity::factory()->create(['title' => 'Corso di Storia', 'activity_type' => ActivityType::REMEDIAL]);

    Livewire::actingAs($admin)->test('pages::activities.index', ['activityType' => ActivityType::REMEDIAL])
        ->set('search', 'matematica')
        ->assertSee('Corso di Matematica')
        ->assertDontSee('Corso di Matematica avanzato')
        ->assertDontSee('Corso di Storia');
});

it('creates and edits both kinds of activity with their specific and common fields', function (ActivityType $type, string $prefix) {
    $admin = activityAdmin();
    $subject = Subject::factory()->create();
    $category = Category::factory()->create();
    $primaryUser = User::factory()->create();
    $primaryUser->assignRole('teacher');
    $secondaryUser = User::factory()->create();
    TeacherProfile::factory()->create(['user_id' => $secondaryUser->id]);
    $parameters = ['activityType' => $type];

    $this->actingAs($admin)->get(route($prefix.'.create'))
        ->assertSee('Nuovo '.$type->label())
        ->assertSee($type === ActivityType::REMEDIAL ? 'Materia' : 'Categoria')
        ->assertDontSee($type === ActivityType::REMEDIAL ? 'Attività esterna' : 'Materia');
    $component = Livewire::actingAs($admin)->test('pages::activities.create', $parameters)
        ->set('title', 'Attività nuova')
        ->set('internal_id', 'ACT-NEW')
        ->set('user_id', $primaryUser->id)
        ->set('secondary_user_id', $secondaryUser->id)
        ->set('max_students', 12)
        ->set('duration', 3)
        ->set('repetitions', 2)
        ->set('track', 'informatica')
        ->set('track_group', 'triennio')
        ->set('note', 'Nota');

    if ($type === ActivityType::REMEDIAL) {
        $component->set('subject_id', $subject->id)->set('year', 3);
    } else {
        $component->set('category_id', $category->id)->set('external', '1');
    }

    $component->call('save')->assertHasNoErrors()->assertRedirect(route($prefix.'.index'));
    $activity = Activity::where('internal_id', 'ACT-NEW')->firstOrFail();
    expect($activity->activity_type)->toBe($type);
    $this->assertDatabaseHas('activities', [
        'id' => $activity->id, 'user_id' => $primaryUser->id, 'secondary_user_id' => $secondaryUser->id,
        'max_students' => 12, 'duration' => 3, 'repetitions' => 2,
        'track' => 'informatica', 'track_group' => 'triennio', 'note' => 'Nota',
    ]);

    if ($type === ActivityType::REMEDIAL) {
        $this->assertDatabaseHas('remedial_activities', ['activity_id' => $activity->id, 'subject_id' => $subject->id, 'year' => 3]);
    } else {
        $this->assertDatabaseHas('enrichment_activities', ['activity_id' => $activity->id, 'category_id' => $category->id, 'external' => true]);
    }

    $this->get(route($prefix.'.edit', $activity))
        ->assertSeeLivewire('pages::activities.edit')
        ->assertSee('Modifica '.$type->label())
        ->assertSee('Attività nuova');
    $edit = Livewire::actingAs($admin)->test('pages::activities.edit', $parameters + ['activity' => $activity])
        ->assertSet('title', 'Attività nuova')
        ->set('title', 'Attività modificata')
        ->set('max_students', 16);
    if ($type === ActivityType::REMEDIAL) {
        $edit->set('year', 4);
    } else {
        $edit->set('external', '0');
    }
    $edit->call('save')->assertHasNoErrors()->assertRedirect(route($prefix.'.index'));

    $this->assertDatabaseHas('activities', ['id' => $activity->id, 'title' => 'Attività modificata', 'max_students' => 16]);
    if ($type === ActivityType::REMEDIAL) {
        $this->assertDatabaseHas('remedial_activities', ['activity_id' => $activity->id, 'year' => 4, 'subject_id' => $subject->id]);
    } else {
        $this->assertDatabaseHas('enrichment_activities', ['activity_id' => $activity->id, 'external' => false, 'category_id' => $category->id]);
    }
})->with([
    'rinforzo' => [ActivityType::REMEDIAL, 'remedial-activities'],
    'potenziamento' => [ActivityType::ENRICHMENT, 'enrichment-activities'],
]);

it('rejects invalid fields without creating an activity', function () {
    $admin = activityAdmin();

    Livewire::actingAs($admin)->test('pages::activities.create', ['activityType' => ActivityType::REMEDIAL])
        ->set('title', 'Rinforzo')
        ->set('subject_id', 999999)
        ->set('year', 256)
        ->set('duration', 256)
        ->call('save')
        ->assertHasErrors(['subject_id' => 'exists', 'year' => 'max', 'duration' => 'max']);

    $this->assertDatabaseMissing('activities', ['title' => 'Rinforzo']);
});

it('preserves imported values and creates missing details when editing', function () {
    $admin = activityAdmin();
    $teacher = TeacherProfile::factory()->create();
    $activity = Activity::factory()->create([
        'internal_id' => 'IMPORTED-LONG-ID',
        'activity_type' => ActivityType::ENRICHMENT,
        'secondary_user_id' => $teacher->user_id,
    ]);

    Livewire::actingAs($admin)->test('pages::activities.edit', ['activityType' => ActivityType::ENRICHMENT, 'activity' => $activity])
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('activities', [
        'id' => $activity->id,
        'internal_id' => 'IMPORTED-LONG-ID',
        'secondary_user_id' => $activity->secondary_user_id,
    ]);
    $this->assertDatabaseHas('enrichment_activities', ['activity_id' => $activity->id, 'category_id' => null, 'external' => null]);
});

it('shows only teachers in both selectors on create and edit pages', function (ActivityType $type, string $prefix) {
    $admin = activityAdmin();
    $teacher = User::factory()->create(['name' => 'Docente', 'surname' => 'Selezionabile']);
    $teacher->assignRole('teacher');
    $profile = TeacherProfile::factory()->create();
    $student = User::factory()->create(['name' => 'Alunno', 'surname' => 'Escluso']);
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => $type]);

    foreach ([route($prefix.'.create'), route($prefix.'.edit', $activity)] as $url) {
        $this->actingAs($admin)->get($url)
            ->assertSee($teacher->email)
            ->assertSee($profile->user->email)
            ->assertDontSee($student->email);
    }
})->with([
    'rinforzo' => [ActivityType::REMEDIAL, 'remedial-activities'],
    'potenziamento' => [ActivityType::ENRICHMENT, 'enrichment-activities'],
]);

it('rejects non-teacher selections in both teacher fields', function (ActivityType $type) {
    $admin = activityAdmin();
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create(['activity_type' => $type]);

    Livewire::actingAs($admin)->test('pages::activities.create', ['activityType' => $type])
        ->set('title', 'Non valida')
        ->set('user_id', $student->id)
        ->set('secondary_user_id', $student->id)
        ->call('save')
        ->assertHasErrors(['user_id' => 'exists', 'secondary_user_id' => 'exists']);

    Livewire::actingAs($admin)->test('pages::activities.edit', ['activityType' => $type, 'activity' => $activity])
        ->set('user_id', $student->id)
        ->set('secondary_user_id', $student->id)
        ->call('save')
        ->assertHasErrors(['user_id' => 'exists', 'secondary_user_id' => 'exists']);

    $this->assertDatabaseMissing('activities', ['title' => 'Non valida']);
    $this->assertDatabaseHas('activities', ['id' => $activity->id, 'user_id' => null, 'secondary_user_id' => null]);
})->with([
    'rinforzo' => [ActivityType::REMEDIAL],
    'potenziamento' => [ActivityType::ENRICHMENT],
]);

it('rejects an edit or deletion through the wrong activity section', function () {
    $admin = activityAdmin();
    $activity = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);

    $this->actingAs($admin)->get(route('remedial-activities.edit', $activity))->assertNotFound();
    $this->get(route('remedial-activities.edit', 999999))->assertNotFound();
    Livewire::actingAs($admin)->test('pages::activities.index', ['activityType' => ActivityType::REMEDIAL])
        ->call('confirmDelete', $activity->id)->assertNotFound();
    $this->assertModelExists($activity);
});

it('deletes an activity from its own section', function () {
    $admin = activityAdmin();
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);

    Livewire::actingAs($admin)->test('pages::activities.index', ['activityType' => ActivityType::REMEDIAL])
        ->call('confirmDelete', $activity->id)
        ->call('delete')
        ->assertHasNoErrors();

    $this->assertModelMissing($activity);
});

it('protects management routes from non administrators and preserves old links', function () {
    $admin = activityAdmin();
    $activity = Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL]);
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->get(route('remedial-activities.index'))->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('remedial-activities.index'))->assertForbidden();
    $this->get(route('remedial-activities.edit', $activity))->assertForbidden();
    Livewire::actingAs($student)->test('pages::activities.create', ['activityType' => ActivityType::REMEDIAL])->assertForbidden();
    Livewire::actingAs($student)->test('pages::activities.edit', ['activityType' => ActivityType::REMEDIAL, 'activity' => $activity])->assertForbidden();
    $this->actingAs($admin)->get(route('activities.edit', $activity))
        ->assertRedirect(route('remedial-activities.edit', $activity));
});
