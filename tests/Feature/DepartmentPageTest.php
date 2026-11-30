<?php

use App\Models\Department;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

function departmentAdmin(): User
{
    test()->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

it('shows responsible teachers instead of internal ids in the department table', function () {
    $admin = departmentAdmin();
    $department = Department::factory()->create(['description' => 'Scienze', 'internal_id' => 'DIP-123']);
    Department::factory()->create(['description' => 'Lettere']);
    foreach ([['Anna', 'Rossi'], ['Luca', 'Verdi']] as [$name, $surname]) {
        $user = User::factory()->create(compact('name', 'surname'));
        TeacherProfile::factory()->create(['user_id' => $user->id, 'responsible_department_id' => $department->id]);
    }

    $page = Livewire::actingAs($admin)->test('pages::departments.index')
        ->assertSeeInOrder(['Descrizione', 'Responsabile', 'Data Creazione', 'Azioni'])
        ->assertDontSee('ID Interno')
        ->assertDontSee('DIP-123');

    $document = new DOMDocument;
    $document->loadHTML($page->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    expect($xpath->query("//tr[@data-flux-row][td[normalize-space(.)='Scienze']]")->length)->toBe(1)
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='Scienze']]/td)[2])"))->toContain('Anna Rossi', 'Luca Verdi')
        ->and($xpath->query("//tr[@data-flux-row][td[normalize-space(.)='Lettere']]")->length)->toBe(1)
        ->and($xpath->evaluate("normalize-space((//tr[@data-flux-row][td[normalize-space(.)='Lettere']]/td)[2])"))->toBe('');
});

it('creates a department without a responsible teacher when no teachers exist', function () {
    $admin = departmentAdmin();

    Livewire::actingAs($admin)->test('pages::departments.create')
        ->assertSee('Responsabile')
        ->assertSee('Nessun docente disponibile.')
        ->set('description', 'Scienze')
        ->set('internal_id', 'SCI')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('departments.index'));

    $this->assertDatabaseHas('departments', ['description' => 'Scienze', 'internal_id' => 'SCI']);
});

it('creates a department with an unassigned teacher', function () {
    $admin = departmentAdmin();
    $teacher = TeacherProfile::factory()->create(['responsible_department_id' => null]);

    Livewire::actingAs($admin)->test('pages::departments.create')
        ->set('description', 'Scienze')
        ->set('responsibleId', (string) $teacher->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($teacher->fresh()->responsible_department_id)->toBe(Department::where('description', 'Scienze')->firstOrFail()->id);
});

it('creates a department and transfers its responsible teacher', function () {
    $admin = departmentAdmin();
    $previous = Department::factory()->create(['description' => 'Lettere']);
    $teacher = TeacherProfile::factory()->create(['responsible_department_id' => $previous->id]);

    Livewire::actingAs($admin)->test('pages::departments.create')
        ->assertSee($teacher->user->name.' '.$teacher->user->surname)
        ->assertSee('responsabile di Lettere')
        ->set('description', 'Scienze')
        ->set('responsibleId', (string) $teacher->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('departments.index'));

    $department = Department::where('description', 'Scienze')->firstOrFail();
    expect($teacher->fresh()->responsible_department_id)->toBe($department->id);
});

it('replaces and removes a department responsible teacher', function () {
    $admin = departmentAdmin();
    $department = Department::factory()->create();
    $previous = Department::factory()->create(['description' => 'Altro dipartimento']);
    $old = TeacherProfile::factory()->create(['responsible_department_id' => $department->id]);
    $new = TeacherProfile::factory()->create(['responsible_department_id' => $previous->id]);

    Livewire::actingAs($admin)->test('pages::departments.edit', ['department' => $department])
        ->assertSet('responsibleId', (string) $old->id)
        ->assertSee('responsabile di Altro dipartimento')
        ->set('responsibleId', (string) $new->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('departments.index'));

    expect($old->fresh()->responsible_department_id)->toBeNull()
        ->and($new->fresh()->responsible_department_id)->toBe($department->id);

    Livewire::actingAs($admin)->test('pages::departments.edit', ['department' => $department])
        ->set('responsibleId', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($new->fresh()->responsible_department_id)->toBeNull();
});

it('preserves multiple responsible teachers until one is explicitly selected', function () {
    $admin = departmentAdmin();
    $department = Department::factory()->create();
    $teachers = TeacherProfile::factory()->count(2)->create(['responsible_department_id' => $department->id]);

    Livewire::actingAs($admin)->test('pages::departments.edit', ['department' => $department])
        ->assertSee('Più responsabili')
        ->set('description', 'Aggiornato')
        ->call('save')
        ->assertHasNoErrors();

    expect($department->coordinators()->count())->toBe(2);

    Livewire::actingAs($admin)->test('pages::departments.edit', ['department' => $department])
        ->set('responsibleId', (string) $teachers[0]->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($teachers[0]->fresh()->responsible_department_id)->toBe($department->id)
        ->and($teachers[1]->fresh()->responsible_department_id)->toBeNull();
});

it('rejects invalid responsible teachers without creating or changing a department', function () {
    $admin = departmentAdmin();
    $department = Department::factory()->create(['description' => 'Iniziale']);
    $teacher = TeacherProfile::factory()->create(['responsible_department_id' => $department->id]);

    Livewire::actingAs($admin)->test('pages::departments.create')
        ->set('description', 'Nuovo')
        ->set('responsibleId', '99999999')
        ->call('save')
        ->assertHasErrors(['responsibleId' => 'exists'])
        ->assertSee('Il docente selezionato non esiste.');

    Livewire::actingAs($admin)->test('pages::departments.edit', ['department' => $department])
        ->set('description', 'Modificato')
        ->set('responsibleId', '99999999')
        ->call('save')
        ->assertHasErrors(['responsibleId' => 'exists']);

    $this->assertDatabaseMissing('departments', ['description' => 'Nuovo']);
    $this->assertDatabaseHas('departments', ['id' => $department->id, 'description' => 'Iniziale']);
    expect($teacher->fresh()->responsible_department_id)->toBe($department->id);
});

it('requires permission to update a previous department when transferring its responsible teacher', function () {
    test()->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->givePermissionTo('departments.create');
    $previous = Department::factory()->create();
    $teacher = TeacherProfile::factory()->create(['responsible_department_id' => $previous->id]);

    Livewire::actingAs($user)->test('pages::departments.create')
        ->set('description', 'Nuovo')
        ->set('responsibleId', (string) $teacher->id)
        ->call('save')
        ->assertForbidden();

    $this->assertDatabaseMissing('departments', ['description' => 'Nuovo']);
    expect($teacher->fresh()->responsible_department_id)->toBe($previous->id);
});

it('does not transfer a teacher during editing without access to the previous department', function () {
    test()->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->givePermissionTo('departments.edit');
    $department = Department::factory()->create(['description' => 'Iniziale']);
    $previous = Department::factory()->create();
    $teacher = TeacherProfile::factory()->create(['responsible_department_id' => $previous->id]);
    Gate::before(fn (User $actingUser, string $ability, array $arguments) => $ability === 'update' && ($arguments[0] ?? null) instanceof Department && $arguments[0]->is($previous) ? false : null);

    Livewire::actingAs($user)->test('pages::departments.edit', ['department' => $department])
        ->set('description', 'Modificato')
        ->set('responsibleId', (string) $teacher->id)
        ->call('save')
        ->assertForbidden();

    expect($teacher->fresh()->responsible_department_id)->toBe($previous->id)
        ->and($department->fresh()->description)->toBe('Iniziale');
});

it('rechecks permission to edit the target department when saving', function () {
    $admin = departmentAdmin();
    $department = Department::factory()->create();
    $teacher = TeacherProfile::factory()->create(['responsible_department_id' => null]);
    $component = Livewire::actingAs($admin)->test('pages::departments.edit', ['department' => $department])
        ->set('responsibleId', (string) $teacher->id);
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->actingAs($student);
    $component->call('save')->assertForbidden();

    expect($teacher->fresh()->responsible_department_id)->toBeNull();
});
