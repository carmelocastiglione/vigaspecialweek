<?php

use App\Models\ActivityRepetitionSlot;
use App\Models\ScheduleSlot;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\ScheduleSlotSeeder;
use Livewire\Livewire;

function slotAdmin(): User
{
    test()->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

it('restricts slot settings to admins and links them below FAQ', function () {
    $admin = slotAdmin();
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->get(route('settings.admin.slots'))->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('settings.admin.slots'))->assertForbidden();
    $this->actingAs($admin)->get(route('settings.admin.index'))
        ->assertSeeInOrder(['FAQ', 'Slot'])
        ->assertSee('href="'.route('settings.admin.slots').'"', false);
    $this->get(route('settings.admin.slots'))->assertOk()->assertSee('Nessuno slot presente');
});

it('creates, edits and deletes slots', function () {
    $component = Livewire::actingAs(slotAdmin())->test('pages::settings.admin.slots')
        ->set('dayOfWeek', '2')
        ->set('slotNumber', '1')
        ->set('startTime', '08:00')
        ->set('endTime', '10:00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Slot aggiunto.')
        ->assertSee('08:00–10:00');

    $slot = ScheduleSlot::query()->sole();
    expect($slot->day_of_week)->toBe(2)->and($slot->start_time)->toBe('08:00:00');

    $component->call('edit', $slot->id)
        ->assertSet('startTime', '08:00')
        ->set('endTime', '09:30')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editingSlotId', null);
    expect($slot->fresh()->end_time)->toBe('09:30:00');

    $component->call('delete', $slot->id)->assertSee('Nessuno slot presente');
    $this->assertModelMissing($slot);
});

it('validates times, duplicates and overlaps', function () {
    ScheduleSlot::factory()->create(['day_of_week' => 1, 'slot_number' => 1, 'start_time' => '08:00:00', 'end_time' => '10:00:00']);
    $component = Livewire::actingAs(slotAdmin())->test('pages::settings.admin.slots');

    $component->set('dayOfWeek', '7')->set('slotNumber', '')->set('startTime', '')->set('endTime', '')
        ->call('save')
        ->assertHasErrors(['dayOfWeek' => 'in', 'slotNumber' => 'required', 'startTime' => 'required', 'endTime' => 'required']);

    $component->set('dayOfWeek', '1')->set('slotNumber', '1')->set('startTime', '10:00')->set('endTime', '09:00')
        ->call('save')
        ->assertHasErrors(['slotNumber' => 'unique', 'endTime' => 'after']);

    $component->set('slotNumber', '2')->set('startTime', '09:00')->set('endTime', '11:00')
        ->call('save')
        ->assertHasErrors(['startTime']);

    $component->set('startTime', '10:00')->call('save')->assertHasNoErrors();
    expect(ScheduleSlot::query()->count())->toBe(2);
});

it('refuses to delete a slot used in the planning and shows why', function () {
    $slot = ScheduleSlot::factory()->create();
    ActivityRepetitionSlot::factory()->create(['schedule_slot_id' => $slot->id]);

    Livewire::actingAs(slotAdmin())->test('pages::settings.admin.slots')
        ->assertSee('In uso: 1')
        ->call('delete', $slot->id)
        ->assertDispatched('toast-show', fn ($event, $params) => str_contains($params['slots']['text'], 'Impossibile eliminare lo slot')
            && str_contains($params['slots']['text'], '1 ripetizione'));

    $this->assertModelExists($slot);
});

it('rechecks administrator authorization on each action', function (string $action) {
    $slot = ScheduleSlot::factory()->create();
    $component = Livewire::actingAs(slotAdmin())->test('pages::settings.admin.slots');
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->actingAs($student);
    $component->call($action, ...in_array($action, ['edit', 'delete']) ? [$slot->id] : [])->assertForbidden();
    $this->assertDatabaseCount('schedule_slots', 1);
})->with(['edit', 'save', 'cancelEdit', 'delete']);

it('seeds the default weekly slots once without overwriting edits', function () {
    $this->seed(ScheduleSlotSeeder::class);
    expect(ScheduleSlot::query()->count())->toBe(15)
        ->and(ScheduleSlot::query()->where('day_of_week', 6)->exists())->toBeFalse();

    ScheduleSlot::query()->where('day_of_week', 1)->where('slot_number', 1)->update(['end_time' => '09:00:00']);
    $this->seed(ScheduleSlotSeeder::class);

    expect(ScheduleSlot::query()->count())->toBe(15)
        ->and(ScheduleSlot::query()->where('day_of_week', 1)->where('slot_number', 1)->value('end_time'))->toBe('09:00:00');
});
