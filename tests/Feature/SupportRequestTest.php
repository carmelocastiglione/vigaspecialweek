<?php

use App\Models\SupportRequest;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

it('allows guests with login problems to submit a support request', function () {
    $this->get(route('login'))->assertOk()->assertSee('Problemi di accesso?')->assertSee(route('support-requests.create', ['category' => 'login']));
    $this->get(route('auth.email'))->assertOk()->assertSee('Problemi di accesso?');
    $this->get(route('support-requests.create', ['category' => 'login']))->assertOk()->assertSee('Problema di accesso');

    $response = $this->post(route('support-requests.store'), [
        'contact_email' => 'guest@example.com',
        'category' => 'login',
        'description' => 'Non riesco ad accedere.',
        'status' => 'resolved',
    ])->assertRedirect(route('support-requests.create'))->assertSessionHas('support_request_reference');
    $reference = $response->getSession()->get('support_request_reference');
    $this->get(route('support-requests.create'))->assertSee("Richiesta inviata. Il numero di riferimento è #{$reference}.");

    $this->assertDatabaseHas('support_requests', [
        'contact_email' => 'guest@example.com',
        'category' => 'login',
        'description' => 'Non riesco ad accedere.',
        'status' => 'new',
        'user_id' => null,
    ]);
});

it('links authenticated submissions to the sender and prefills the contact email', function (string $role) {
    $user = User::factory()->create();
    $user->assignRole($role);

    $this->actingAs($user)->get(route('support-requests.create'))
        ->assertOk()->assertSee('Richieste supporto')->assertSee($user->email);
    $this->post(route('support-requests.store'), [
        'contact_email' => 'reply@example.com',
        'category' => 'site',
        'description' => 'Il sito non funziona.',
        'user_id' => 999,
    ])->assertRedirect();

    $this->assertDatabaseHas('support_requests', [
        'user_id' => $user->id,
        'contact_email' => 'reply@example.com',
    ]);
})->with(['student', 'teacher']);

it('validates submissions and limits repeated public requests', function () {
    $this->post(route('support-requests.store'), [])->assertSessionHasErrors(['contact_email', 'category', 'description']);
    $this->post(route('support-requests.store'), [
        'contact_email' => 'not-an-email',
        'category' => 'invalid',
        'description' => str_repeat('a', 5001),
    ])->assertSessionHasErrors(['contact_email', 'category', 'description']);
    $this->assertDatabaseCount('support_requests', 0);

    for ($i = 0; $i < 9; $i++) {
        $this->post(route('support-requests.store'), []);
    }

    $this->post(route('support-requests.store'), [])->assertTooManyRequests();
});

it('restricts request management to admins', function () {
    $supportRequest = SupportRequest::factory()->create();
    $this->get(route('admin.support-requests.index'))->assertRedirect(route('login'));
    $student = User::factory()->create();
    $student->assignRole('student');
    $this->actingAs($student)->get(route('admin.support-requests.show', $supportRequest))->assertForbidden();
    $this->patch(route('admin.support-requests.update', $supportRequest), ['status' => 'resolved'])->assertForbidden();
    $this->assertDatabaseHas('support_requests', ['id' => $supportRequest->id, 'status' => 'new']);
});

it('lets admins manage shared requests and counts only unresolved requests', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $otherAdmin = User::factory()->create();
    $otherAdmin->assignRole('admin');
    $student = User::factory()->create();
    $student->assignRole('student');
    $supportRequest = SupportRequest::factory()->create(['status' => 'new', 'description' => '<script>alert(1)</script>']);
    SupportRequest::factory()->create(['status' => 'in_progress']);
    SupportRequest::factory()->create(['status' => 'resolved']);

    $response = $this->actingAs($admin)->get(route('admin.support-requests.index'))
        ->assertOk()->assertSee('Richieste supporto')->assertSee($supportRequest->contact_email);
    expect($response->getContent())->toMatch('/data-flux-navlist-badge[^>]*>\s*2\s*<\/span>/');
    expect($response->getContent())
        ->toMatch('/<div[^>]*bg-red-400\/20[^>]*>\s*Nuova\s*<\/div>/')
        ->toMatch('/<div[^>]*bg-yellow-400\/25[^>]*>\s*In gestione\s*<\/div>/')
        ->toMatch('/<div[^>]*bg-green-400\/20[^>]*>\s*Risolta\s*<\/div>/');
    $this->get(route('admin.support-requests.show', $supportRequest))
        ->assertOk()->assertSee($supportRequest->description)->assertDontSee($supportRequest->description, false);

    $this->patch(route('admin.support-requests.update', $supportRequest), [
        'status' => 'in_progress',
        'assigned_to' => $student->id,
        'internal_notes' => 'Nota interna',
    ])->assertSessionHasErrors('assigned_to');
    $this->patch(route('admin.support-requests.update', $supportRequest), [
        'status' => 'resolved',
        'assigned_to' => $otherAdmin->id,
        'internal_notes' => 'Problema risolto',
    ])->assertRedirect(route('admin.support-requests.show', $supportRequest));
    $this->assertDatabaseHas('support_requests', [
        'id' => $supportRequest->id,
        'status' => 'resolved',
        'assigned_to' => $otherAdmin->id,
        'internal_notes' => 'Problema risolto',
    ]);
    $response = $this->get(route('admin.support-requests.index'))->assertOk();
    expect($response->getContent())->toMatch('/data-flux-navlist-badge[^>]*>\s*1\s*<\/span>/');
});

it('provides working links for additional pages of support requests', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $oldest = SupportRequest::factory()->create(['contact_email' => 'oldest@example.com']);
    SupportRequest::factory()->count(20)->create();

    $this->actingAs($admin)->get(route('admin.support-requests.index'))
        ->assertOk()->assertDontSee($oldest->contact_email)->assertSee('Successiva')
        ->assertSee(route('admin.support-requests.index').'?page=2');
    $this->get(route('admin.support-requests.index', ['page' => 2]))
        ->assertOk()->assertSee($oldest->contact_email)->assertSee('Precedente');
});
