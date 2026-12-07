<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    app(SettingsService::class)->set(SettingsService::LIKES_PUBLISHED, true);
});

it('shows only the teacher enrichment activities, including secondary assignments, with their likes', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $other = User::factory()->create();
    $first = Activity::factory()->create(['title' => 'Algebra', 'user_id' => $teacher->id]);
    $second = Activity::factory()->create(['title' => 'Biologia', 'user_id' => $teacher->id]);
    $secondary = Activity::factory()->create(['title' => 'Chimica', 'user_id' => $other->id, 'secondary_user_id' => $teacher->id]);
    Activity::factory()->create(['title' => 'Danza', 'user_id' => null]);
    Activity::factory()->create(['title' => 'Educazione civica', 'user_id' => $teacher->id, 'activity_type' => ActivityType::REMEDIAL]);
    Activity::factory()->create(['title' => 'Fisica', 'user_id' => $other->id, 'secondary_user_id' => $teacher->id, 'activity_type' => ActivityType::REMEDIAL]);
    Activity::factory()->create(['title' => 'Geografia', 'user_id' => $other->id]);
    $first->likedByUsers()->attach(User::factory()->count(2)->create());
    $secondary->likedByUsers()->attach(User::factory()->create());

    $this->actingAs($teacher)->get(route('teacher.activities'))
        ->assertSeeText('Attività proposte')
        ->assertSeeInOrder(['Algebra', 'aria-label="2 mi piace"', 'Biologia', 'aria-label="0 mi piace"', 'Chimica', 'aria-label="1 mi piace"'], false)
        ->assertDontSee('Danza')
        ->assertDontSee('Educazione civica')
        ->assertDontSee('Fisica')
        ->assertDontSee('Geografia');

    Livewire::actingAs($teacher)->test('pages::teacher.activities')
        ->assertViewHas('activities', fn ($activities) => $activities->getCollection()->firstWhere('id', $first->id)->liked_by_users_count === 2
            && $activities->getCollection()->firstWhere('id', $second->id)->liked_by_users_count === 0
            && $activities->getCollection()->firstWhere('id', $secondary->id)->liked_by_users_count === 1
            && $activities->total() === 3);

    $this->get(route('dashboard'))->assertSee(route('teacher.activities'))->assertSeeText('Attività proposte');
});

it('shows an empty state when the teacher has proposed no activities', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    Activity::factory()->create();

    $this->actingAs($teacher)->get(route('teacher.activities'))
        ->assertSee('Nessuna attività di potenziamento proposta.');
});

it('escapes activity titles', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    Activity::factory()->create(['title' => '<script>alert(1)</script>', 'user_id' => $teacher->id]);

    $this->actingAs($teacher)->get(route('teacher.activities'))
        ->assertSee('<script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('allows teachers to browse all their activities across pages', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    Activity::factory()->count(16)
        ->sequence(fn (Sequence $sequence) => ['title' => sprintf('Proposta %02d', $sequence->index)])
        ->create(['user_id' => $teacher->id]);

    Livewire::actingAs($teacher)->test('pages::teacher.activities')
        ->assertSee('Proposta 00')
        ->assertDontSee('Proposta 15')
        ->call('nextPage')
        ->assertSee('Proposta 15')
        ->assertDontSee('Proposta 00');
});

it('redirects guests and refuses users without the teacher role', function (string $role) {
    $user = User::factory()->create();
    $user->assignRole($role);

    $this->get(route('teacher.activities'))->assertRedirect(route('login'));
    $this->actingAs($user)->get(route('teacher.activities'))->assertForbidden();
})->with(['student', 'admin']);

it('rechecks the teacher role on subsequent requests', function () {
    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');
    $component = Livewire::actingAs($teacher)->test('pages::teacher.activities');

    $teacher->removeRole('teacher');

    $component->call('$refresh')->assertForbidden();
});
