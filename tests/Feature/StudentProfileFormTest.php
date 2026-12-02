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
    Livewire::actingAs($this->admin)->test('pages::users.create')
        ->set('name', 'Mario')
        ->set('surname', 'Rossi')
        ->set('email', 'mario@example.test')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->set('profile.type', 'student')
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
