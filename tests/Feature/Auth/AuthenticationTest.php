<?php

use App\Models\User;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('login screen links to email access for administrators', function () {
    $response = $this->get(route('login'));

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = $xpath->query('//a[normalize-space()="Entra con email e password"]');
    $description = $xpath->query('//p[normalize-space()="(solo per amministratori)" and not(ancestor::a)]');

    expect($links)->toHaveCount(1)
        ->and($links->item(0)->getAttribute('href'))->toBe(route('auth.email'))
        ->and($description)->toHaveCount(1);
});

test('users can authenticate using the login screen', function () {
    $this->travelTo('2026-12-05 15:10:00');
    $user = User::factory()->create(['last_login_at' => now()->subDay()]);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
    expect($user->fresh()->last_login_at->toDateTimeString())->toBe(now()->toDateTimeString());
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrorsIn('email');

    $this->assertGuest();
    expect($user->fresh()->last_login_at)->toBeNull();
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});
