<?php

use App\Enums\Track;
use App\Models\SchoolClass;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;

it('creates a class without a coordinator when no teachers exist', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    Livewire::actingAs($admin)->test('pages::school-classes.create')
        ->assertSee('Coordinatore')
        ->assertSee('Nessun docente disponibile.')
        ->assertSet('coordinatorId', null)
        ->set('description', '1A')
        ->set('year', 1)
        ->set('section', 'A')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('school-classes.index'));

    $this->assertDatabaseHas('school_classes', ['description' => '1A', 'year' => 1, 'section' => 'A']);
});

it('creates a class with a coordinator and transfers the teacher from the previous class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $previousClass = SchoolClass::factory()->create(['description' => '2B', 'year' => 2, 'section' => 'B']);
    $teacher = TeacherProfile::factory()->create(['coordinator_class_id' => $previousClass->id]);

    Livewire::actingAs($admin)->test('pages::school-classes.create')
        ->assertSee($teacher->user->name.' '.$teacher->user->surname)
        ->assertSee('coordina 2B')
        ->set('description', '1A')
        ->set('year', 1)
        ->set('section', 'A')
        ->set('coordinatorId', (string) $teacher->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('school-classes.index'));

    $schoolClass = SchoolClass::where('description', '1A')->firstOrFail();
    expect($teacher->fresh()->coordinator_class_id)->toBe($schoolClass->id)
        ->and($previousClass->coordinators()->count())->toBe(0);
});

it('creates a class with a teacher who does not coordinate another class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $teacher = TeacherProfile::factory()->create();

    Livewire::actingAs($admin)->test('pages::school-classes.create')
        ->set('description', '1A')
        ->set('year', 1)
        ->set('section', 'A')
        ->set('coordinatorId', (string) $teacher->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('school-classes.index'));

    $schoolClass = SchoolClass::where('description', '1A')->firstOrFail();
    expect($teacher->fresh()->coordinator_class_id)->toBe($schoolClass->id);
});

it('rejects an invalid coordinator without creating a class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    Livewire::actingAs($admin)->test('pages::school-classes.create')
        ->set('description', '1A')
        ->set('year', 1)
        ->set('section', 'A')
        ->set('coordinatorId', '99999999')
        ->call('save')
        ->assertHasErrors(['coordinatorId' => 'exists'])
        ->assertSee('Il docente selezionato non esiste.');

    $this->assertDatabaseMissing('school_classes', ['description' => '1A']);
});

it('does not allow an unauthorized user to create a class with a coordinator', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $teacher = TeacherProfile::factory()->create();
    $component = Livewire::actingAs($admin)->test('pages::school-classes.create')
        ->set('description', '1A')
        ->set('year', 1)
        ->set('section', 'A')
        ->set('coordinatorId', (string) $teacher->id);

    $student = User::factory()->create();
    $student->assignRole('student');
    $this->actingAs($student);
    $component->call('save')->assertForbidden();

    $this->assertDatabaseMissing('school_classes', ['description' => '1A']);
    expect($teacher->fresh()->coordinator_class_id)->toBeNull();
});

it('does not transfer a coordinator without permission to update the previous class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->givePermissionTo('school-classes.create');
    $previousClass = SchoolClass::factory()->create(['year' => 2, 'section' => 'B']);
    $teacher = TeacherProfile::factory()->create(['coordinator_class_id' => $previousClass->id]);

    Livewire::actingAs($user)->test('pages::school-classes.create')
        ->set('description', '1A')
        ->set('year', 1)
        ->set('section', 'A')
        ->set('coordinatorId', (string) $teacher->id)
        ->call('save')
        ->assertForbidden();

    $this->assertDatabaseMissing('school_classes', ['description' => '1A']);
    expect($teacher->fresh()->coordinator_class_id)->toBe($previousClass->id);
});

it('shows coordinators after the track and leaves the cell empty when none is assigned', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $coordinated = SchoolClass::factory()->create(['description' => '1A', 'internal_id' => 'CLASS-ID-123', 'track' => Track::INFORMATICA]);
    SchoolClass::factory()->create(['description' => '2B', 'track' => Track::AFM]);

    foreach ([['Anna', 'Rossi'], ['Luca', 'Verdi']] as [$name, $surname]) {
        $user = User::factory()->create(compact('name', 'surname'));
        TeacherProfile::factory()->create(['user_id' => $user->id, 'coordinator_class_id' => $coordinated->id]);
    }

    $page = Livewire::actingAs($admin)->test('pages::school-classes.index')
        ->assertSeeInOrder(['Descrizione', 'Indirizzo', 'Coordinatore', 'Data Creazione', 'Azioni'])
        ->assertDontSee('ID Interno')
        ->assertDontSee('Anno')
        ->assertDontSee('Sezione')
        ->assertDontSee('CLASS-ID-123');

    $document = new DOMDocument;
    $document->loadHTML($page->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    expect($xpath->query("//tr[@data-flux-row][td[normalize-space(.)='1A']]")->length)->toBe(1)
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='1A']]/td)[2])"))->toBe('Informatica')
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='1A']]/td)[3])"))->toContain('Anna Rossi', 'Luca Verdi')
        ->and($xpath->query("//tr[@data-flux-row][td[normalize-space(.)='2B']]")->length)->toBe(1)
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='2B']]/td)[3])"))->toBe('');
});

it('replaces a coordinator and transfers the selected teacher from another class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $otherClass = SchoolClass::factory()->create(['description' => 'Altra classe']);
    $oldCoordinator = TeacherProfile::factory()->create(['coordinator_class_id' => $schoolClass->id]);
    $newCoordinator = TeacherProfile::factory()->create(['coordinator_class_id' => $otherClass->id]);

    Livewire::actingAs($admin)->test('pages::school-classes.edit', ['schoolClass' => $schoolClass])
        ->assertSet('coordinatorId', (string) $oldCoordinator->id)
        ->assertSee($newCoordinator->user->name.' '.$newCoordinator->user->surname)
        ->assertSee('Altra classe')
        ->set('coordinatorId', (string) $newCoordinator->id)
        ->set('description', 'Classe aggiornata')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('school-classes.index'));

    expect($oldCoordinator->fresh()->coordinator_class_id)->toBeNull()
        ->and($newCoordinator->fresh()->coordinator_class_id)->toBe($schoolClass->id)
        ->and($schoolClass->fresh()->description)->toBe('Classe aggiornata');
});

it('assigns a coordinator to a class without one', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $teacher = TeacherProfile::factory()->create();

    Livewire::actingAs($admin)->test('pages::school-classes.edit', ['schoolClass' => $schoolClass])
        ->assertSet('coordinatorId', null)
        ->set('coordinatorId', (string) $teacher->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('school-classes.index'));

    expect($teacher->fresh()->coordinator_class_id)->toBe($schoolClass->id);
});

it('can remove a coordinator from a class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $coordinator = TeacherProfile::factory()->create(['coordinator_class_id' => $schoolClass->id]);

    Livewire::actingAs($admin)->test('pages::school-classes.edit', ['schoolClass' => $schoolClass])
        ->set('coordinatorId', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('school-classes.index'));

    expect($coordinator->fresh()->coordinator_class_id)->toBeNull();
});

it('rejects invalid coordinators without saving any changes', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $coordinator = TeacherProfile::factory()->create(['coordinator_class_id' => $schoolClass->id]);

    Livewire::actingAs($admin)->test('pages::school-classes.edit', ['schoolClass' => $schoolClass])
        ->set('description', 'Modifica non valida')
        ->set('coordinatorId', '99999999')
        ->call('save')
        ->assertHasErrors(['coordinatorId' => 'exists'])
        ->assertSee('Il docente selezionato non esiste.');

    expect($coordinator->fresh()->coordinator_class_id)->toBe($schoolClass->id)
        ->and($schoolClass->fresh()->description)->toBe($schoolClass->description);
});

it('preserves multiple existing coordinators until a new selection is made', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $coordinators = TeacherProfile::factory()->count(2)->create(['coordinator_class_id' => $schoolClass->id]);

    Livewire::actingAs($admin)->test('pages::school-classes.edit', ['schoolClass' => $schoolClass])
        ->assertSee('Più coordinatori')
        ->set('description', 'Classe aggiornata')
        ->call('save')
        ->assertHasNoErrors();

    expect($schoolClass->coordinators()->count())->toBe(2);

    Livewire::actingAs($admin)->test('pages::school-classes.edit', ['schoolClass' => $schoolClass])
        ->set('coordinatorId', (string) $coordinators[0]->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($coordinators[0]->fresh()->coordinator_class_id)->toBe($schoolClass->id)
        ->and($coordinators[1]->fresh()->coordinator_class_id)->toBeNull();
});

it('does not allow a user without permission to change the coordinator', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $coordinator = TeacherProfile::factory()->create();
    $component = Livewire::actingAs($admin)->test('pages::school-classes.edit', ['schoolClass' => $schoolClass])
        ->set('coordinatorId', (string) $coordinator->id);

    $student = User::factory()->create();
    $student->assignRole('student');
    $this->actingAs($student);
    $component->call('save')->assertForbidden();

    expect($coordinator->fresh()->coordinator_class_id)->toBeNull();
});
