<?php

use App\Models\Deadline;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;

function deadlineAdmin(): User
{
    test()->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

it('shows the empty state and restricts the settings page to admins', function () {
    $admin = deadlineAdmin();
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->get(route('settings.admin.index'))->assertRedirect(route('login'));
    $this->get(route('settings.admin.deadlines'))->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('settings.admin.index'))->assertForbidden();
    $this->get(route('settings.admin.deadlines'))->assertForbidden();
    $this->actingAs($admin)->get(route('settings.admin.deadlines'))
        ->assertOk()
        ->assertSee('Nessuna scadenza presente');
});

it('links to deadlines below general settings without showing the form on the general page', function () {
    $admin = deadlineAdmin();

    $this->actingAs($admin)->get(route('settings.admin.index'))
        ->assertSeeInOrder(['Generali', 'Scadenze'])
        ->assertSee('href="'.route('settings.admin.deadlines').'"', false)
        ->assertDontSee('Nessuna scadenza presente')
        ->assertDontSee('Aggiungi scadenza');

    $this->get(route('settings.admin.deadlines'))
        ->assertSee('Scadenze informative')
        ->assertSee('Aggiungi scadenza');
});

it('creates, edits, cancels and deletes informational deadlines', function () {
    $admin = deadlineAdmin();
    $component = Livewire::actingAs($admin)->test('pages::settings.admin.deadlines')
        ->set('title', '  Termine iscrizioni  ')
        ->set('date', '2026-01-15')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Scadenza aggiunta.')
        ->assertSee('Termine iscrizioni');

    $deadline = Deadline::query()->sole();
    expect($deadline->title)->toBe('Termine iscrizioni')
        ->and($deadline->date->format('Y-m-d'))->toBe('2026-01-15');

    $component->call('edit', $deadline->id)
        ->assertSet('date', '2026-01-15')
        ->set('title', 'Da annullare')
        ->call('cancelEdit')
        ->assertSet('title', '')
        ->assertSet('editingDeadlineId', null)
        ->call('edit', $deadline->id)
        ->set('title', 'Termine aggiornato')
        ->set('date', '2026-02-20')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Scadenza aggiornata.')
        ->assertSee('Termine aggiornato')
        ->assertDontSee('Termine iscrizioni');

    $this->assertDatabaseHas('deadlines', ['id' => $deadline->id, 'title' => 'Termine aggiornato']);
    expect($deadline->fresh()->date->format('Y-m-d'))->toBe('2026-02-20');
    $component->call('edit', $deadline->id)->call('delete', $deadline->id)
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Scadenza eliminata.')
        ->assertSet('editingDeadlineId', null)
        ->assertSee('Nessuna scadenza presente');
    $this->assertModelMissing($deadline);
});

it('validates required fields, title length and calendar dates without saving', function () {
    $admin = deadlineAdmin();
    $component = Livewire::actingAs($admin)->test('pages::settings.admin.deadlines')
        ->set('title', '   ')
        ->set('date', '')
        ->call('save')
        ->assertHasErrors(['title' => 'required', 'date' => 'required'])
        ->set('title', str_repeat('a', 256))
        ->set('date', '2026-02-30')
        ->call('save')
        ->assertHasErrors(['title' => 'max', 'date' => 'date_format']);

    $this->assertDatabaseCount('deadlines', 0);

    $deadline = Deadline::factory()->create(['title' => 'Originale']);
    $component->call('edit', $deadline->id)
        ->set('date', 'not-a-date')
        ->call('save')
        ->assertHasErrors(['date' => 'date_format']);
    expect($deadline->fresh()->title)->toBe('Originale');
});

it('rechecks administrator authorization on each action', function (string $action) {
    $admin = deadlineAdmin();
    $student = User::factory()->create();
    $student->assignRole('student');
    $deadline = Deadline::factory()->create();
    $component = Livewire::actingAs($admin)->test('pages::settings.admin.deadlines')
        ->set('title', 'Non autorizzato')
        ->set('date', '2026-12-01');

    $this->actingAs($student);
    $component->call($action, ...in_array($action, ['edit', 'delete']) ? [$deadline->id] : [])
        ->assertForbidden();
    $this->assertDatabaseCount('deadlines', 1);
    $this->assertDatabaseHas('deadlines', ['id' => $deadline->id, 'title' => $deadline->title]);
})->with(['edit', 'save', 'cancelEdit', 'delete']);

it('supports the dashboard query for upcoming deadlines in date order', function () {
    $this->travelTo(now()->setDate(2026, 11, 19)->startOfDay());
    Deadline::factory()->create(['title' => 'Passata', 'date' => '2026-11-18']);
    Deadline::factory()->create(['title' => 'Futura', 'date' => '2026-12-01']);
    Deadline::factory()->create(['title' => 'Oggi', 'date' => '2026-11-19']);

    $deadlines = Deadline::whereDate('date', '>=', today())->orderBy('date')->get();

    expect($deadlines->pluck('title')->all())->toBe(['Oggi', 'Futura']);
});
