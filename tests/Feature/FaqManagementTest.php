<?php

use App\Models\Faq;
use App\Models\User;
use Database\Seeders\FaqSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Livewire\Livewire;

function faqAdmin(): User
{
    test()->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

it('shows the empty state and restricts FAQ settings to admins', function () {
    $admin = faqAdmin();
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->get(route('settings.admin.faqs'))->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('settings.admin.faqs'))->assertForbidden();
    $this->actingAs($admin)->get(route('settings.admin.faqs'))
        ->assertOk()
        ->assertSee('Nessuna FAQ presente');
});

it('links to FAQ settings below deadlines', function () {
    $admin = faqAdmin();

    $this->actingAs($admin)->get(route('settings.admin.index'))
        ->assertSeeInOrder(['Scadenze', 'FAQ'])
        ->assertSee('href="'.route('settings.admin.faqs').'"', false)
        ->assertDontSee('Nessuna FAQ presente');

    $this->get(route('settings.admin.faqs'))
        ->assertSee('Gestisci le domande e le risposte visibili nella homepage.')
        ->assertSee('Aggiungi FAQ');
});

it('creates, edits, cancels and deletes FAQs', function () {
    $admin = faqAdmin();
    $component = Livewire::actingAs($admin)->test('pages::settings.admin.faqs')
        ->set('question', '  Come posso partecipare?  ')
        ->set('answer', '  Consulta le attività disponibili.  ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'FAQ aggiunta.')
        ->assertSee('Come posso partecipare?');

    $faq = Faq::query()->sole();
    expect($faq->question)->toBe('Come posso partecipare?')
        ->and($faq->answer)->toBe('Consulta le attività disponibili.');

    $component->call('edit', $faq->id)
        ->set('question', 'Da annullare')
        ->call('cancelEdit')
        ->assertSet('question', '')
        ->assertSet('editingFaqId', null)
        ->call('edit', $faq->id)
        ->set('question', 'Come scelgo un’attività?')
        ->set('answer', 'Apri la pagina delle attività.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'FAQ aggiornata.')
        ->assertSee('Come scelgo un’attività?')
        ->assertDontSee('Come posso partecipare?');

    $this->assertDatabaseHas('faqs', ['id' => $faq->id, 'question' => 'Come scelgo un’attività?']);
    expect($faq->fresh()->answer)->toBe('Apri la pagina delle attività.');

    $component->call('edit', $faq->id)->call('delete', $faq->id)
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'FAQ eliminata.')
        ->assertSet('editingFaqId', null)
        ->assertSee('Nessuna FAQ presente');
    $this->assertModelMissing($faq);
});

it('validates required FAQ fields and question length without saving', function () {
    $admin = faqAdmin();
    $component = Livewire::actingAs($admin)->test('pages::settings.admin.faqs')
        ->set('question', '   ')
        ->set('answer', '')
        ->call('save')
        ->assertHasErrors(['question' => 'required', 'answer' => 'required'])
        ->set('question', str_repeat('a', 256))
        ->set('answer', 'Risposta valida')
        ->call('save')
        ->assertHasErrors(['question' => 'max']);

    $this->assertDatabaseCount('faqs', 0);

    $faq = Faq::factory()->create();
    $component->call('edit', $faq->id)
        ->set('answer', '   ')
        ->call('save')
        ->assertHasErrors(['answer' => 'required']);

    expect($faq->fresh()->answer)->toBe($faq->answer);
});

it('rechecks administrator authorization on each action', function (string $action) {
    $admin = faqAdmin();
    $student = User::factory()->create();
    $student->assignRole('student');
    $faq = Faq::factory()->create();
    $component = Livewire::actingAs($admin)->test('pages::settings.admin.faqs')
        ->set('question', 'Non autorizzata')
        ->set('answer', 'Risposta non autorizzata');

    $this->actingAs($student);
    $component->call($action, ...in_array($action, ['edit', 'delete']) ? [$faq->id] : [])
        ->assertForbidden();

    $this->assertDatabaseCount('faqs', 1);
    $this->assertDatabaseHas('faqs', ['id' => $faq->id, 'question' => $faq->question]);
})->with(['edit', 'save', 'cancelEdit', 'delete']);

it('seeds the current FAQ entries once', function () {
    $this->seed(FaqSeeder::class);
    $seededCount = Faq::query()->count();

    $this->seed(FaqSeeder::class);

    expect($seededCount)->toBeGreaterThan(0)
        ->and(Faq::query()->count())->toBe($seededCount);
    $this->assertDatabaseHas('faqs', [
        'question' => "Che cos'è la Viga Special Week?",
    ]);
});
