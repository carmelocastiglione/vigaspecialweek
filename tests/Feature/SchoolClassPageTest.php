<?php

use App\Enums\Track;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\Subject;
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
    StudentProfile::factory()->count(2)->create(['school_class_id' => $coordinated->id]);

    foreach ([['Anna', 'Rossi'], ['Luca', 'Verdi']] as [$name, $surname]) {
        $user = User::factory()->create(compact('name', 'surname'));
        TeacherProfile::factory()->create(['user_id' => $user->id, 'coordinator_class_id' => $coordinated->id]);
    }

    $page = Livewire::actingAs($admin)->test('pages::school-classes.index')
        ->assertSeeInOrder(['Descrizione', 'Indirizzo', 'Alunni', 'Coordinatore', 'Data Creazione', 'Azioni'])
        ->assertDontSee('ID Interno')
        ->assertDontSee('Anno')
        ->assertDontSee('Sezione')
        ->assertDontSee('CLASS-ID-123');

    $document = new DOMDocument;
    $document->loadHTML($page->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    expect($xpath->query("//tr[@data-flux-row][td[normalize-space(.)='1A']]")->length)->toBe(1)
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='1A']]/td)[2])"))->toBe('Informatica')
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='1A']]/td)[3])"))->toBe('2')
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='1A']]/td)[4])"))->toContain('Anna Rossi', 'Luca Verdi')
        ->and($xpath->query("//tr[@data-flux-row][td[normalize-space(.)='2B']]")->length)->toBe(1)
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='2B']]/td)[3])"))->toBe('0')
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='2B']]/td)[4])"))->toBe('');
});

it('links class management from the action menu and keeps student controls off the edit page', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();

    Livewire::actingAs($admin)->test('pages::school-classes.index')
        ->assertSee('Gestione classe')
        ->assertSee(route('school-classes.manage', $schoolClass));

    Livewire::actingAs($admin)->test('pages::school-classes.edit', ['schoolClass' => $schoolClass])
        ->assertDontSee('Alunni della classe')
        ->assertDontSee('Aggiungi alunno');
});

it('restricts the class management page to administrators', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->actingAs($admin)->get(route('school-classes.manage', $schoolClass))->assertOk();
    $this->actingAs($student)->get(route('school-classes.manage', $schoolClass))->assertForbidden();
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

it('lists students and removes and reassigns an existing profile without deleting its account', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id, 'internal_id' => 'ST-1']);
    $student->user->assignRole('student');

    $component = Livewire::actingAs($admin)->test('pages::school-classes.manage', ['schoolClass' => $schoolClass])
        ->assertSee($student->user->surname.' '.$student->user->name)
        ->assertSee($student->user->email)
        ->call('removeStudent', $student->id)
        ->assertHasNoErrors()
        ->assertSee('Nessun alunno in questa classe.')
        ->assertSee('Senza classe');

    expect($student->fresh()->school_class_id)->toBeNull();
    $this->assertModelExists($student->user);
    $this->assertDatabaseHas('student_profiles', ['id' => $student->id, 'internal_id' => 'ST-1', 'school_class_id' => null]);
    expect($student->user->fresh()->hasRole('student'))->toBeTrue();

    $component->set('studentProfileToAdd', $student->id)->call('addStudent')->assertHasNoErrors();
    expect($student->fresh()->school_class_id)->toBe($schoolClass->id);
});

it('transfers an existing student from another class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $otherClass = SchoolClass::factory()->create(['description' => 'Altra classe']);
    $student = StudentProfile::factory()->create(['school_class_id' => $otherClass->id]);

    Livewire::actingAs($admin)->test('pages::school-classes.manage', ['schoolClass' => $schoolClass])
        ->assertSee('Altra classe')
        ->set('studentProfileToAdd', $student->id)
        ->call('addStudent')
        ->assertHasNoErrors();

    expect($student->fresh()->school_class_id)->toBe($schoolClass->id);
});

it('rejects invalid additions and removal of students from another class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $student = StudentProfile::factory()->create();
    $currentStudent = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);

    $component = Livewire::actingAs($admin)->test('pages::school-classes.manage', ['schoolClass' => $schoolClass])
        ->call('addStudent')
        ->assertHasErrors(['studentProfileToAdd' => 'required'])
        ->set('studentProfileToAdd', 99999999)
        ->call('addStudent')
        ->assertHasErrors(['studentProfileToAdd' => 'exists'])
        ->set('studentProfileToAdd', $currentStudent->id)
        ->call('addStudent')
        ->assertHasErrors(['studentProfileToAdd'])
        ->call('removeStudent', $student->id)
        ->assertHasErrors(['profile.school_class_id']);

    expect($student->fresh()->school_class_id)->not->toBeNull()
        ->and($currentStudent->fresh()->school_class_id)->toBe($schoolClass->id);
});

it('blocks removal and transfer of students with recovery recommendations', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $otherClass = SchoolClass::factory()->create();
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $teacher = TeacherProfile::factory()->create();
    $assignment = $teacher->teachingAssignments()->create([
        'school_class_id' => $schoolClass->id,
        'subject_id' => Subject::factory()->create()->id,
    ]);
    $assignment->recommendedStudents()->attach($student);

    Livewire::actingAs($admin)->test('pages::school-classes.manage', ['schoolClass' => $schoolClass])
        ->call('removeStudent', $student->id)
        ->assertHasErrors(['profile.school_class_id'])
        ->assertSee('Rimuovi le segnalazioni di recupero prima di cambiare la classe.');

    Livewire::actingAs($admin)->test('pages::school-classes.manage', ['schoolClass' => $otherClass])
        ->set('studentProfileToAdd', $student->id)
        ->call('addStudent')
        ->assertHasErrors(['profile.school_class_id'])
        ->assertSee('Rimuovi le segnalazioni di recupero prima di cambiare la classe.');

    expect($student->fresh()->school_class_id)->toBe($schoolClass->id);
    $this->assertDatabaseHas('recovery_recommendations', ['teaching_assignment_id' => $assignment->id, 'student_profile_id' => $student->id]);
});

it('preserves both profiles when an inconsistent user is removed from a class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $teacher = TeacherProfile::factory()->create(['user_id' => $student->user_id]);

    Livewire::actingAs($admin)->test('pages::school-classes.manage', ['schoolClass' => $schoolClass])
        ->call('removeStudent', $student->id)
        ->assertHasErrors(['profile.school_class_id'])
        ->assertSee('Questo utente ha già due profili.');

    expect($student->fresh()->school_class_id)->toBe($schoolClass->id);
    $this->assertModelExists($teacher);
});

it('checks class and user permissions when changing students', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $schoolClass = SchoolClass::factory()->create();
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $component = Livewire::actingAs($admin)->test('pages::school-classes.manage', ['schoolClass' => $schoolClass]);

    $limitedUser = User::factory()->create();
    $limitedUser->givePermissionTo('school-classes.edit');
    $this->actingAs($limitedUser);
    $component->call('removeStudent', $student->id)->assertForbidden();

    $component = Livewire::actingAs($admin)->test('pages::school-classes.manage', ['schoolClass' => $schoolClass])
        ->set('studentProfileToAdd', $student->id);
    $unauthorized = User::factory()->create();
    $this->actingAs($unauthorized);
    $component->call('addStudent')->assertForbidden();

    expect($student->fresh()->school_class_id)->toBe($schoolClass->id);
});

it('allows editing an unassigned student without requiring a class', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = StudentProfile::factory()->create(['school_class_id' => null]);
    $student->user->assignRole('student');

    Livewire::actingAs($admin)->test('pages::users.edit', ['user' => $student->user])
        ->set('name', 'Nuovo nome')
        ->call('save')
        ->assertHasNoErrors();

    expect($student->fresh()->school_class_id)->toBeNull()
        ->and($student->user->fresh()->name)->toBe('Nuovo nome');
});
