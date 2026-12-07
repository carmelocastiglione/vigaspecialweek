<?php

use App\Models\Activity;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

it('lets an admin impersonate a student and return without recording logins', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create(['last_login_at' => '2026-12-01 10:00:00']);
    $admin->assignRole('admin');
    $student = User::factory()->create(['last_login_at' => null]);
    $student->assignRole('student');

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('admin.impersonate.start', $student))
        ->assertRedirect(route('dashboard'))
        ->assertSessionMissing('auth.password_confirmed_at');
    $this->assertAuthenticatedAs($student);

    $this->get(route('dashboard'))
        ->assertSeeText('Stai impersonificando')
        ->assertSeeText($student->name)
        ->assertSeeText('Torna al mio account');
    $this->get(route('home'))->assertSeeText('Stai impersonificando');
    $this->get(route('auth.email'))->assertSeeText('Torna al mio account');
    $this->get(route('users.index'))->assertForbidden();

    $this->post(route('admin.impersonate.stop'))->assertRedirect(route('users.index'));
    $this->assertAuthenticatedAs($admin);
    $this->get(route('dashboard'))->assertDontSeeText('Stai impersonificando');
    expect($student->fresh()->last_login_at)->toBeNull();
    expect($admin->fresh()->last_login_at->toDateTimeString())->toBe('2026-12-01 10:00:00');
});

it('permits impersonating another admin but refuses nested impersonation', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $otherAdmin = User::factory()->create();
    $otherAdmin->assignRole('admin');
    $thirdUser = User::factory()->create();

    $this->actingAs($admin)->post(route('admin.impersonate.start', $otherAdmin))
        ->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($otherAdmin);
    $this->post(route('admin.impersonate.start', $thirdUser))->assertForbidden();
    $this->post(route('admin.impersonate.stop'))->assertRedirect(route('users.index'));
    $this->assertAuthenticatedAs($admin);
});

it('refuses starting impersonation without an admin or for oneself', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->post(route('admin.impersonate.start', $student))->assertRedirect(route('login'));
    $this->actingAs($student)->post(route('admin.impersonate.start', $admin))->assertForbidden();
    $this->actingAs($admin)->post(route('admin.impersonate.start', $admin))->assertForbidden();
});

it('refuses returning to an admin when no impersonation is active', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->actingAs($student)->post(route('admin.impersonate.stop'))->assertForbidden();
    $this->assertAuthenticatedAs($student);
});

it('permits real student actions in maintenance without allowing other students access', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $activity = Activity::factory()->create();
    $student->likedActivities()->attach($activity);
    app(SettingsService::class)->set(SettingsService::LIKES_PUBLISHED, true);
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);

    $this->actingAs($admin)->post(route('admin.impersonate.start', $student))
        ->assertRedirect(route('dashboard'));
    $this->get(route('student.activities'))->assertOk()->assertSeeText('Torna al mio account');
    Livewire::test('pages::student.activities')->call('unlike', $activity->id)->assertHasNoErrors();
    $this->assertDatabaseMissing('activity_likes', ['user_id' => $student->id, 'activity_id' => $activity->id]);
    $this->post(route('admin.impersonate.stop'))->assertRedirect(route('users.index'));

    $this->actingAs($student)->get(route('student.activities'))->assertServiceUnavailable();
});

it('allows returning when maintenance is enabled after impersonation starts', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->actingAs($admin)->post(route('admin.impersonate.start', $student));
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);

    foreach (['dashboard', 'home', 'auth.email'] as $route) {
        $this->get(route($route))->assertSeeInOrder([
            'La modalità manutenzione è attiva.',
            'Stai impersonificando',
            'Torna al mio account',
        ]);
    }
    $this->post(route('admin.impersonate.stop'))->assertRedirect(route('users.index'));
    $this->assertAuthenticatedAs($admin);
});

it('ends an invalid impersonation session if the original admin loses their role', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->actingAs($admin)->post(route('admin.impersonate.start', $student));
    $admin->removeRole('admin');

    $this->post(route('admin.impersonate.stop'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');
    $this->assertGuest();
});

it('ends an impersonation session if its active user no longer matches the target', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $other = User::factory()->create();

    $this->actingAs($student)
        ->withSession(['impersonation' => ['original_user_id' => $admin->id, 'user_id' => $other->id]])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');
    $this->assertGuest();
});

it('logs out without changing the impersonated users remember token', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create(['remember_token' => 'student-remember-token']);
    $student->assignRole('student');

    $this->actingAs($admin)->post(route('admin.impersonate.start', $student));
    $this->post(route('logout'))->assertRedirect(route('home'));

    $this->assertGuest();
    expect($student->fresh()->remember_token)->toBe('student-remember-token');
});

it('offers a confirmation for another user in the admin user list', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();

    Livewire::actingAs($admin)->test('pages::users.index')
        ->call('confirmImpersonation', $student->id)
        ->assertSee('Vuoi accedere come')
        ->assertSee($student->name)
        ->assertSee(route('admin.impersonate.start', $student));
});

it('keeps the users separate database session valid while an admin impersonates them', function () {
    config(['session.driver' => 'database']);
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    Auth::forgetGuards();
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $cookieName = config('session.cookie');

    $studentLogin = $this->post(route('login.store'), ['email' => $student->email, 'password' => 'password']);
    $studentCookie = $studentLogin->getCookie($cookieName)->getValue();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    Auth::forgetGuards();
    $adminLogin = $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);
    $adminCookie = $adminLogin->getCookie($cookieName)->getValue();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    Auth::forgetGuards();

    $start = $this->withCookie($cookieName, $adminCookie)
        ->post(route('admin.impersonate.start', $student))
        ->assertRedirect(route('dashboard'));
    $impersonatingCookie = $start->getCookie($cookieName)->getValue();
    $this->assertDatabaseHas('sessions', ['id' => $impersonatingCookie, 'user_id' => $student->id]);
    $this->assertDatabaseHas('sessions', ['id' => $studentCookie, 'user_id' => $student->id]);

    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    Auth::forgetGuards();
    $stop = $this->withCookie($cookieName, $impersonatingCookie)
        ->post(route('admin.impersonate.stop'))
        ->assertRedirect(route('users.index'));
    $restoredCookie = $stop->getCookie($cookieName)->getValue();
    $this->assertDatabaseHas('sessions', ['id' => $restoredCookie, 'user_id' => $admin->id]);

    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    Auth::forgetGuards();
    $this->withCookie($cookieName, $studentCookie)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSeeText('Stai impersonificando');
    $this->assertAuthenticatedAs($student);
});

it('rejects a stale admin component request after switching to a student', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');

    $html = $this->actingAs($admin)->get(route('users.index'))->getContent();
    preg_match('/wire:snapshot="([^"]+)"/', $html, $matches);
    $snapshot = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $this->post(route('admin.impersonate.start', $student))->assertRedirect(route('dashboard'));
    $this->postJson(route('default-livewire.update'), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'filterByRole', 'params' => ['student']]],
        ]],
    ], ['X-Livewire' => 'true'])->assertForbidden();
});
