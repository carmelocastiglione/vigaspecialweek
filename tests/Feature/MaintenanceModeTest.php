<?php

use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\Request;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;

it('defaults maintenance to off when no value has been saved', function () {
    expect(app(SettingsService::class)->isMaintenanceModeEnabled())->toBeFalse();
});

it('stores typed values for additional application settings', function () {
    $settings = app(SettingsService::class);
    $settings->set('school_calendar', ['year' => 2027, 'published' => false]);

    expect($settings->get('school_calendar'))->toBe([
        'year' => 2027,
        'published' => false,
    ]);
});

it('shows maintenance to guests and non-admins while admins retain access', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);

    $student = User::factory()->create();
    $student->assignRole('student');

    $teacher = User::factory()->create();
    $teacher->assignRole('teacher');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->get(route('home'))
        ->assertServiceUnavailable()
        ->assertSeeText('Manutenzione');

    $this->actingAs($student)->get(route('dashboard'))
        ->assertServiceUnavailable()
        ->assertSeeText('Manutenzione');
    $this->assertAuthenticatedAs($student);

    $this->actingAs($teacher)->get(route('dashboard'))
        ->assertServiceUnavailable()
        ->assertSeeText('Manutenzione');

    $this->actingAs($admin)->get(route('dashboard'))->assertOk();
});

it('shows the maintenance banner across authenticated admin pages', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);

    $this->actingAs($admin)->get(route('settings.admin.index'))
        ->assertOk()
        ->assertSeeText('La modalità manutenzione è attiva. Solo gli amministratori possono accedere.');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText('La modalità manutenzione è attiva. Solo gli amministratori possono accedere.');
});

it('does not authenticate a non-admin through Google while maintenance is active', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create();
    $student->assignRole('student');
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);
    Socialite::fake('google', SocialiteUser::fake(['email' => $student->email]));

    $this->get(route('auth.google.callback'))
        ->assertServiceUnavailable()
        ->assertSeeText('Manutenzione');

    $this->assertGuest();
    expect($student->fresh()->google_id)->toBeNull();
});

it('blocks Livewire requests from logged-in non-admins during maintenance', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create();
    $student->assignRole('student');
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);

    $this->actingAs($student)
        ->post(route('default-livewire.update'), [])
        ->assertServiceUnavailable()
        ->assertSeeText('Manutenzione');
});

it('allows an admin to authenticate through Google during maintenance', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);
    Socialite::fake('google', SocialiteUser::fake(['email' => $admin->email, 'id' => 'google-admin']));

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($admin);
    expect($admin->fresh()->google_id)->toBe('google-admin');
});

it('verifies the Google server certificate in every environment', function (string $environment) {
    $this->app['env'] = $environment;
    $user = User::factory()->create();
    $googleUser = SocialiteUser::fake(['email' => $user->email, 'id' => 'google-user']);
    $provider = new class($googleUser) extends GoogleProvider
    {
        public ?bool $verifiesCertificate = null;

        public function __construct(private SocialiteUser $googleUser)
        {
            parent::__construct(Request::create('/auth/google/callback'), '', '', '');
        }

        public function user(): SocialiteUser
        {
            $this->verifiesCertificate = $this->getHttpClient()->getConfig('verify');

            return $this->googleUser;
        }
    };
    Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('dashboard', absolute: false));

    expect($provider->verifiesCertificate)->toBeTrue();
    $this->assertAuthenticatedAs($user);
})->with(['local', 'staging', 'production']);

it('lets an admin disable maintenance from general settings and restores access', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);

    Livewire::actingAs($admin)
        ->test('pages::settings.admin.index')
        ->assertSet('maintenanceMode', true)
        ->assertSee('data-flux-switch', escape: false)
        ->call('toggleMaintenanceMode')
        ->assertHasNoErrors()
        ->assertSet('maintenanceMode', false);

    expect(app(SettingsService::class)->isMaintenanceModeEnabled())->toBeFalse();

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSeeText('La modalità manutenzione è attiva. Solo gli amministratori possono accedere.');

    $this->actingAs($student)->get(route('dashboard'))->assertOk();
});

it('does not allow non-admins to change general settings', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create();
    $student->assignRole('student');

    Livewire::actingAs($student)
        ->test('pages::settings.admin.index')
        ->assertForbidden();
});

it('allows a logged-in non-admin to log out during maintenance', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $student = User::factory()->create();
    $student->assignRole('student');
    app(SettingsService::class)->set(SettingsService::MAINTENANCE_MODE_KEY, true);

    $this->actingAs($student)->post(route('logout'))->assertRedirect(route('home'));

    $this->assertGuest();
});
