<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

it('shows the primary teacher when assigned on the likes page', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $teacher = User::factory()->create(['name' => 'Mario', 'surname' => 'Rossi']);
    $secondaryTeacher = User::factory()->create(['name' => 'Giulia', 'surname' => 'Verdi']);
    Activity::factory()->create([
        'title' => 'Attività assegnata',
        'user_id' => $teacher->id,
        'secondary_user_id' => $secondaryTeacher->id,
    ]);
    Activity::factory()->create(['title' => 'Attività non assegnata']);

    $this->actingAs($admin)->get(route('admin.likes'))
        ->assertSee('Docente')
        ->assertSee('Mario Rossi')
        ->assertDontSee('Giulia Verdi')
        ->assertSee('Non assegnato');
});
