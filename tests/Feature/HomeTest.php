<?php

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Faq;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RoleAndPermissionSeeder;

test('la homepage è accessibile a tutti', function () {
    $response = $this->get(route('home'));
    $response->assertOk();
});

test('la homepage contiene il titolo principale', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('Viga Special Week');
});

test('la homepage contiene il sottotitolo', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('La tua settimana per approfondire, crescere e recuperare');
});

test('guest users vedono il link login', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('Entra');
});

test('guest users vedono il link attività disponibili', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('Attività disponibili');
});

test('i pulsanti delle attività nella homepage portano al catalogo pubblico per gli ospiti', function () {
    app(SettingsService::class)->set(SettingsService::LIKES_PUBLISHED, true);
    $response = $this->get(route('home'));

    expect(substr_count($response->getContent(), 'href="'.route('public.activities').'"'))->toBe(2);
    $response->assertDontSee('href="'.route('activities.index').'"', escape: false);
});

test('i pulsanti delle attività nella homepage portano alla pagina studenti per gli studenti', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    app(SettingsService::class)->set(SettingsService::LIKES_PUBLISHED, true);
    $student = User::factory()->create();
    $student->assignRole('student');

    $response = $this->actingAs($student)->get(route('home'));

    expect(substr_count($response->getContent(), 'href="'.route('student.activities').'"'))->toBe(2);
});

test('utenti autenticati vedono il link dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('home'));
    $response->assertSeeText('Dashboard');
});

test('la homepage contiene la sezione Come funziona', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('Come funziona');
    $response->assertSeeText('Sfoglia');
    $response->assertSeeText('Accedi');
    $response->assertSeeText('Scegli');
    $response->assertSeeText('Partecipa');
});

test('la homepage contiene la sezione I numeri della Viga Special Week', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('I numeri della Viga Special Week');
    $response->assertSeeText('Attività disponibili');
    $response->assertSeeText('Insegnanti coinvolti');
    $response->assertSeeText('Ore di arricchimento');
});

test('la homepage mostra le statistiche delle attività e dei docenti coinvolti', function () {
    [$firstTeacher, $secondTeacher, $thirdTeacher] = User::factory()->count(3)->create();

    Activity::factory()->create(['user_id' => $firstTeacher->id, 'secondary_user_id' => $secondTeacher->id, 'duration' => 2]);
    Activity::factory()->create(['user_id' => $secondTeacher->id, 'secondary_user_id' => $firstTeacher->id, 'duration' => 5, 'repetitions' => 3]);
    Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL, 'user_id' => $thirdTeacher->id, 'duration' => 9]);
    Activity::factory()->create(['activity_type' => ActivityType::REMEDIAL, 'user_id' => null, 'secondary_user_id' => null]);

    $response = $this->get(route('home'));

    $response->assertViewHas('activitiesCount', 2)
        ->assertViewHas('teachersCount', 3)
        ->assertViewHas('enrichmentHours', 7)
        ->assertSeeTextInOrder(['I numeri della Viga Special Week', '2', 'Attività disponibili', '3', 'Insegnanti coinvolti', '7h', 'Ore di arricchimento']);
});

test('la homepage mostra statistiche pari a zero quando non ci sono attività', function () {
    $response = $this->get(route('home'));

    $response->assertViewHas('activitiesCount', 0)
        ->assertViewHas('teachersCount', 0)
        ->assertViewHas('enrichmentHours', 0)
        ->assertSeeText('0h');
});

test('la homepage contiene la sezione FAQ', function () {
    Faq::factory()->create([
        'question' => "Che cos'è la Viga Special Week?",
    ]);

    $response = $this->get(route('home'));
    $response->assertSeeText('Domande frequenti');
    $response->assertSeeText('Che cos\'è la Viga Special Week?');
});

test('la homepage omette la sezione FAQ quando non ci sono domande', function () {
    $response = $this->get(route('home'));

    $response->assertDontSee('id="faq"', escape: false)
        ->assertDontSeeText('Domande frequenti');
});

test('la homepage mostra le risposte FAQ come testo escapato', function () {
    Faq::factory()->create([
        'answer' => '<script>alert(1)</script>',
    ]);

    $response = $this->get(route('home'));

    $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', escape: false)
        ->assertDontSee('<script>alert(1)</script>', escape: false);
});

test('la homepage contiene i link di navigazione anchor', function () {
    Faq::factory()->create();

    $response = $this->get(route('home'));
    $response->assertSeeText('Attività');
    $response->assertSeeText('Come funziona');
    $response->assertSeeText('Statistiche');
    $response->assertSeeText('FAQ');
});

test('la homepage contiene le feature della sezione attività', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('Attività varie');
    $response->assertSeeText('Libertà di scelta');
    $response->assertSeeText('Conosci altri studenti');
});

test('la homepage contiene le informazioni sulla settimana', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('Scopri le attività di potenziamento disponibili');
    $response->assertSeeText('Puoi iniziare a sfogliare tutte le attività proposte anche senza accedere.');
});

test('banner manutenzione non appare per guest users', function () {
    $response = $this->get(route('home'));
    $response->assertDontSee('x-maintenance-banner', escape: false);
});

test('banner manutenzione non appare per utenti normali', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('home'));
    $response->assertDontSee('x-maintenance-banner', escape: false);
});

test('banner impersonazione non appare per utenti normali', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('home'));
    $response->assertDontSee('x-impersonation-banner', escape: false);
});

test('la homepage contiene il footer con il credito', function () {
    $response = $this->get(route('home'));
    $response->assertSeeText('Made with');
    $response->assertSeeText('Viga Special Week Team');
});

test('i link della navigazione anchor utilizzano scroll-mt-20', function () {
    Faq::factory()->create();

    $response = $this->get(route('home'));
    $response->assertSee('id="attivita-disponibili"', escape: false);
    $response->assertSee('id="come-funziona"', escape: false);
    $response->assertSee('id="numeri"', escape: false);
    $response->assertSee('id="faq"', escape: false);
});
