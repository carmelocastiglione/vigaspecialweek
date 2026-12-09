<?php

use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

it('lists users and filters them by name or surname', function () {
    User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    User::factory()->create(['name' => 'Luca', 'surname' => 'Bianchi']);

    Livewire::test('user-search-select')
        ->assertSee('Rossi')
        ->assertSee('Bianchi')
        ->set('term', 'bian')
        ->assertSee('Bianchi')
        ->assertDontSee('Rossi');
});

it('stores the selected user id and shows the full name', function () {
    $user = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);

    Livewire::test('user-search-select')
        ->call('select', $user->id)
        ->assertSet('value', $user->id)
        ->assertSet('term', 'Mario Rossi');
});

it('clears the selection when the text is edited', function () {
    $user = User::factory()->create();

    Livewire::test('user-search-select', ['value' => $user->id])
        ->assertSet('term', "{$user->name} {$user->surname}")
        ->set('term', 'x')
        ->assertSet('value', null);
});

it('lists and selects only users with a teacher role or profile when restricted to teachers', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $teacher = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    $teacher->assignRole('teacher');
    $profile = TeacherProfile::factory()->create();
    $student = User::factory()->create(['name' => 'Luca', 'surname' => 'Bianchi']);
    $student->assignRole('student');

    $component = Livewire::test('user-search-select', ['teachersOnly' => true])
        ->assertSee($teacher->email)
        ->assertSee($profile->user->email)
        ->assertDontSee($student->email)
        ->set('term', 'ross')
        ->assertSee($teacher->email)
        ->assertDontSee($student->email)
        ->call('select', $teacher->id)
        ->assertSet('value', $teacher->id);

    expect(fn () => $component->call('select', $student->id))->toThrow(ModelNotFoundException::class);
});

it('finds teachers by name, surname or full name regardless of case', function (string $term) {
    $this->seed(RoleAndPermissionSeeder::class);
    $teacher = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    $teacher->assignRole('teacher');
    $other = User::factory()->create(['name' => 'Luca', 'surname' => 'Bianchi']);
    $other->assignRole('teacher');
    $student = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    $student->assignRole('student');

    Livewire::test('user-search-select', ['teachersOnly' => true])
        ->set('term', $term)
        ->assertSee($teacher->email)
        ->assertDontSee($other->email)
        ->assertDontSee($student->email);
})->with([
    'name' => ['mArIo'],
    'surname' => ['ROSSI'],
    'full name' => ['mARIO rOSSI'],
    'surname and name' => ['rOSSI mARIO'],
]);

it('searches and selects only users with a student role or profile when restricted to students', function (string $term) {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create(['name' => 'Ada', 'surname' => 'Rossi']);
    $student->assignRole('student');
    $profile = StudentProfile::factory()->create();
    $teacher = User::factory()->create(['name' => 'Ada', 'surname' => 'Rossi']);
    $teacher->assignRole('teacher');

    $component = Livewire::test('user-search-select', ['studentsOnly' => true])
        ->assertSee($profile->user->email)
        ->set('term', $term)
        ->assertSee($student->email)
        ->assertDontSee($teacher->email)
        ->call('select', $student->id)
        ->assertSet('value', $student->id)
        ->set('term', 'altro')
        ->assertSet('value', null);

    expect(fn () => $component->call('select', $teacher->id))->toThrow(ModelNotFoundException::class);
})->with(['ada', 'rossi', 'ada rossi', 'rossi ada']);
