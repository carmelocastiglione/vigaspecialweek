<?php

use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('searches users by name but not by email', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $user = User::factory()->create([
        'name' => 'Marcella',
        'surname' => 'Verdi',
        'email' => 'solo-contatto-utenti@example.test',
    ]);

    Livewire::actingAs($admin)->test('pages::users.index')
        ->assertSee($user->email)
        ->set('search', 'MARCELLA')
        ->assertSee($user->email)
        ->set('search', 'solo-contatto-utenti')
        ->assertDontSee($user->email);
});

it('searches users by surname without case sensitivity and respects the role filter', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create(['name' => 'Admin', 'surname' => 'Admin']);
    $admin->assignRole('admin');

    $teacher = User::factory()->create(['name' => 'Marcella', 'surname' => 'Verdi']);
    $teacher->assignRole('teacher');
    $student = User::factory()->create(['name' => 'Giulia', 'surname' => 'Verdi']);
    $student->assignRole('student');
    $other = User::factory()->create(['name' => 'Paolo', 'surname' => 'Bianchi']);
    $other->assignRole('teacher');

    Livewire::actingAs($admin)->test('pages::users.index')
        ->set('search', 'eRd')
        ->assertSee($teacher->email)
        ->assertSee($student->email)
        ->assertDontSee($other->email)
        ->call('filterByRole', 'teacher')
        ->assertSee($teacher->email)
        ->assertDontSee($student->email)
        ->assertDontSee($other->email);
});

it('shows role counts without profile controls', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    User::factory()->count(2)->create()->each(fn (User $user) => $user->assignRole('teacher'));
    User::factory()->count(3)->create()->each(fn (User $user) => $user->assignRole('student'));

    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->assertSeeInOrder(['Admin', '1', 'Docenti', '2', 'Studenti', '3'])
        ->assertDontSee('Tutti i profili')
        ->assertDontSee('Profilo');
});

it('filters and unfilters users by the selected role', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');

    $student = User::factory()->create();
    $student->assignRole('student');

    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('filterByRole', 'student')
        ->assertSet('roleFilter', 'student')
        ->assertSee($student->email)
        ->assertDontSee($teacher->email)
        ->call('filterByRole', 'student')
        ->assertSet('roleFilter', '')
        ->assertSee($teacher->email);
});

it('counts and filters users with roles other than admin, teacher and student', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Role::create(['name' => 'segreteria']);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $other = User::factory()->create();
    $other->assignRole('segreteria');

    $student = User::factory()->create();
    $student->assignRole('student');

    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->assertSeeInOrder(['Altri ruoli', '1'])
        ->call('filterByRole', 'other')
        ->assertSee($other->email)
        ->assertDontSee($student->email);
});

it('lists the teaching assignments that will be deleted with a teacher', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $profile = TeacherProfile::factory()->create();
    $teacher = $profile->user;
    $teacher->assignRole('teacher');
    $assignment = $profile->teachingAssignments()->create([
        'school_class_id' => SchoolClass::factory()->create()->id,
        'subject_id' => Subject::factory()->create()->id,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('confirmDelete', $teacher->id)
        ->assertSee('Verranno eliminate anche 1 assegnazioni')
        ->assertSee($assignment->schoolClass->description)
        ->assertSee($assignment->subject->description);
});
