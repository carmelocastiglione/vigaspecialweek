<?php

use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('creates a student without class and with an optional internal id', function () {
    Livewire::actingAs($this->admin)->test('pages::users.create', ['type' => 'student'])
        ->set('name', 'Mario')
        ->set('surname', 'Rossi')
        ->set('email', 'mario@example.test')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->set('profile.internal_id', 'S-1')
        ->call('save')
        ->assertHasNoErrors();

    $profile = User::where('email', 'mario@example.test')->first()->studentProfile;
    expect($profile->school_class_id)->toBeNull()->and($profile->internal_id)->toBe('S-1');
});

it('updates the internal id of a student and clears the class', function () {
    $student = StudentProfile::factory()->create(['school_class_id' => SchoolClass::factory()->create()->id]);

    Livewire::actingAs($this->admin)->test('pages::users.edit', ['user' => $student->user])
        ->assertSet('profile.school_class_id', (string) $student->school_class_id)
        ->set('profile.school_class_id', '')
        ->set('profile.internal_id', 'S-2')
        ->call('save')
        ->assertHasNoErrors();

    expect($student->fresh()->school_class_id)->toBeNull()->and($student->fresh()->internal_id)->toBe('S-2');
});

it('rejects a student internal id already used by another student', function () {
    StudentProfile::factory()->create(['internal_id' => 'S-3']);
    $student = StudentProfile::factory()->create();

    Livewire::actingAs($this->admin)->test('pages::users.edit', ['user' => $student->user])
        ->set('profile.internal_id', 'S-3')
        ->call('save')
        ->assertHasErrors(['profile.internal_id']);
});

it('forces the type and role of the form regardless of tampered state', function () {
    Livewire::actingAs($this->admin)->test('pages::users.create', ['type' => 'student'])
        ->set('name', 'Mario')
        ->set('surname', 'Rossi')
        ->set('email', 'tamper@example.test')
        ->set('profile.type', 'teacher')
        ->set('userType', 'student')
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'tamper@example.test')->first();
    expect($user->hasRole('student'))->toBeTrue()->and($user->studentProfile)->not->toBeNull()->and($user->teacherProfile)->toBeNull();
});

it('creates a generic user without profile or preselected role', function () {
    Livewire::actingAs($this->admin)->test('pages::users.create')
        ->assertSet('roles', [])
        ->assertDontSee('Tipo di profilo')
        ->set('name', 'Gen')
        ->set('surname', 'Erico')
        ->set('email', 'gen@example.test')
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'gen@example.test')->first();
    expect($user->roles)->toBeEmpty()->and($user->studentProfile)->toBeNull()->and($user->teacherProfile)->toBeNull();
});

it('serves the teacher form and rejects unknown types', function () {
    $this->actingAs($this->admin)->get(route('users.create', 'teacher'))->assertOk()->assertSee('Dipartimento');
    $this->actingAs($this->admin)->get(route('users.create', 'altro'))->assertNotFound();
});

it('does not allow changing the profile type or student and teacher roles when editing', function () {
    $student = StudentProfile::factory()->create();
    $student->user->assignRole('student');

    Livewire::actingAs($this->admin)->test('pages::users.edit', ['user' => $student->user])
        ->assertDontSee('Tipo di profilo')
        ->assertSeeInOrder(['Admin', 'Studente', 'Docente'])
        ->set('profile.type', 'teacher')
        ->set('roles', [])
        ->call('save')
        ->assertHasNoErrors();

    $user = $student->user->fresh();
    expect($user->hasRole('student'))->toBeTrue()->and($user->studentProfile)->not->toBeNull()->and($user->teacherProfile)->toBeNull();
});

it('lists every role on creation with student and teacher not assignable', function () {
    Livewire::actingAs($this->admin)->test('pages::users.create', ['type' => 'teacher'])
        ->assertSeeInOrder(['Admin', 'Studente', 'Docente'])
        ->assertSee('non sono assegnabili manualmente')
        ->assertSeeHtml('disabled');
});
