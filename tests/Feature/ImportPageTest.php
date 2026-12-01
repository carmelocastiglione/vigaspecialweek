<?php

use App\Enums\ActivityType;
use App\Enums\Track;
use App\Enums\TrackGroup;
use App\Models\Activity;
use App\Models\Category;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\EnrichmentActivity;
use App\Models\RemedialActivity;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\CsvImportService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function importAdmin(): User
{
    test()->seed(RoleAndPermissionSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

function importCsv(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('import.csv', $contents);
}

it('restricts the page and actions to administrators', function () {
    $admin = importAdmin();
    $student = User::factory()->create();
    $student->assignRole('student');

    $this->get(route('imports.index'))->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('imports.index'))->assertForbidden();
    $component = Livewire::actingAs($admin)->test('pages::imports.index');
    $this->actingAs($admin)->get(route('dashboard'))->assertSee(route('imports.index'));
    $this->actingAs($student)->get(route('dashboard'))->assertDontSee(route('imports.index'));
    $this->actingAs($student);
    $component->call('selectType', 'categories')->assertForbidden();
});

it('shows missing and existing data while keeping populated types importable', function () {
    $admin = importAdmin();
    Category::create(['internal_id' => 'AR1', 'description' => 'Arte']);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->assertSee('Categorie')
        ->assertSee('1 record presenti')
        ->assertSee('Dati presenti')
        ->assertSee('Da importare: nessun dato')
        ->call('selectType', 'categories')
        ->assertSee('id_cat_corso;descrizione');
});

it('requires confirmation and prevents non-admins from emptying a table', function () {
    $admin = importAdmin();
    $student = User::factory()->create();
    $student->assignRole('student');
    $category = Category::factory()->create();
    Livewire::actingAs($admin)->test('pages::imports.index')->call('emptyTable')->assertForbidden();
    Livewire::actingAs($admin)->test('pages::imports.index')->call('confirmEmpty', 'users')->assertNotFound();
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'categories')
        ->assertSee('Questa operazione è irreversibile.');
    $this->assertModelExists($category);

    $this->actingAs($student);
    $component->call('emptyTable')->assertForbidden();
    $this->assertModelExists($category);
});

it('deletes only unlinked categories and reports both counts', function () {
    $admin = importAdmin();
    $linked = Category::factory()->create();
    $unlinked = Category::factory()->create();
    $activity = EnrichmentActivity::factory()->create(['category_id' => $linked->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'categories')
        ->call('emptyTable')
        ->assertSet('showEmptyModal', false)
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Categorie: 1 record eliminati; 1 non eliminabili perché collegati ad altri dati.');

    $this->assertModelMissing($unlinked);
    $this->assertModelExists($linked);
    $this->assertDatabaseHas('enrichment_activities', ['id' => $activity->id, 'category_id' => $linked->id]);
});

it('empties multiple batches and reports a completely successful result', function () {
    $admin = importAdmin();
    Category::factory()->count(205)->create();
    $classroom = Classroom::create([
        'description' => 'Aula 1',
        'capacity' => 20,
        'floor' => 'terra',
        'building' => 'sede centrale',
        'type' => 'aula',
    ]);

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'categories')
        ->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Categorie: 205 record eliminati; 0 non eliminabili perché collegati ad altri dati.');

    $this->assertDatabaseCount('categories', 0);
    $this->assertModelExists($classroom);

    $component->call('confirmEmpty', 'classrooms')->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Aule: 1 record eliminati; 0 non eliminabili perché collegati ad altri dati.');
    $this->assertModelMissing($classroom);
});

it('rechecks assignment permissions before emptying the table', function () {
    $admin = importAdmin();
    $teacher = TeacherProfile::factory()->create();
    $assignment = $teacher->teachingAssignments()->create([
        'school_class_id' => SchoolClass::factory()->create()->id,
        'subject_id' => Subject::factory()->create()->id,
    ]);
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'assignments');
    Role::findByName('admin')->revokePermissionTo('assignments.delete');

    $component->call('emptyTable')->assertForbidden();
    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'assignments')
        ->assertForbidden();
    $this->assertModelExists($assignment);
});

it('preserves departments linked to teachers, coordinators or subjects', function () {
    $admin = importAdmin();
    $teacherDepartment = Department::factory()->create();
    $coordinatedDepartment = Department::factory()->create();
    $subjectDepartment = Department::factory()->create();
    $unlinked = Department::factory()->create();
    $teacher = TeacherProfile::factory()->create([
        'department_id' => $teacherDepartment->id,
        'responsible_department_id' => $coordinatedDepartment->id,
    ]);
    $subject = Subject::factory()->create(['department_id' => $subjectDepartment->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'departments')
        ->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Dipartimenti: 1 record eliminati; 3 non eliminabili perché collegati ad altri dati.');

    $this->assertModelMissing($unlinked);
    $this->assertModelExists($teacherDepartment);
    $this->assertModelExists($coordinatedDepartment);
    $this->assertModelExists($subjectDepartment);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $teacher->id, 'department_id' => $teacherDepartment->id, 'responsible_department_id' => $coordinatedDepartment->id]);
    $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'department_id' => $subjectDepartment->id]);
});

it('preserves subjects linked to remedial activities', function () {
    $admin = importAdmin();
    $linked = Subject::factory()->create(['department_id' => null]);
    $unlinked = Subject::factory()->create(['department_id' => null]);
    $activity = RemedialActivity::factory()->create(['subject_id' => $linked->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'subjects')
        ->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Materie: 1 record eliminati; 1 non eliminabili perché collegati ad altri dati.');

    $this->assertModelMissing($unlinked);
    $this->assertDatabaseHas('remedial_activities', ['id' => $activity->id, 'subject_id' => $linked->id]);
});

it('preserves linked profiles, classes and assignments without deleting their users or recommendations', function () {
    $admin = importAdmin();
    $schoolClass = SchoolClass::factory()->create();
    $teacher = TeacherProfile::factory()->create(['coordinator_class_id' => $schoolClass->id]);
    $student = StudentProfile::factory()->create(['school_class_id' => $schoolClass->id]);
    $subject = Subject::factory()->create(['department_id' => $teacher->department_id]);
    $assignment = $teacher->teachingAssignments()->create(['school_class_id' => $schoolClass->id, 'subject_id' => $subject->id]);
    $assignment->recommendedStudents()->attach($student);
    $freeTeacher = TeacherProfile::factory()->create();
    $freeStudent = StudentProfile::factory()->create();
    $freeClass = SchoolClass::factory()->create();
    $component = Livewire::actingAs($admin)->test('pages::imports.index');

    foreach ([
        'teachers' => 'Docenti: 1 record eliminati; 1 non eliminabili',
        'students' => 'Alunni: 1 record eliminati; 1 non eliminabili',
        'assignments' => 'Assegnazioni docente-classe-materia: 0 record eliminati; 1 non eliminabili',
        'school-classes' => 'Classi: 2 record eliminati; 1 non eliminabili',
    ] as $type => $message) {
        $component->call('confirmEmpty', $type)->call('emptyTable')
            ->assertDispatched('toast-show', fn ($event, $params) => str_starts_with($params['slots']['text'], $message));
    }

    $this->assertModelExists($teacher);
    $this->assertModelExists($student);
    $this->assertModelExists($schoolClass);
    $this->assertModelExists($assignment);
    $this->assertModelMissing($freeTeacher);
    $this->assertModelMissing($freeStudent);
    $this->assertModelMissing($freeClass);
    $this->assertDatabaseHas('users', ['id' => $freeTeacher->user_id]);
    $this->assertDatabaseHas('users', ['id' => $freeStudent->user_id]);
    $this->assertDatabaseHas('recovery_recommendations', ['teaching_assignment_id' => $assignment->id, 'student_profile_id' => $student->id]);
});

it('optionally deletes only teachers and their unlinked users together', function () {
    $admin = importAdmin();
    $freeTeacher = TeacherProfile::factory()->create();
    $freeTeacher->user->assignRole('teacher');
    $multiRole = TeacherProfile::factory()->create();
    $multiRole->user->assignRole(['teacher', 'student']);
    $linkedUser = TeacherProfile::factory()->create();
    $activity = Activity::factory()->create(['user_id' => $linkedUser->user_id]);
    $linkedProfile = TeacherProfile::factory()->create();
    $linkedProfile->teachingAssignments()->create([
        'school_class_id' => SchoolClass::factory()->create()->id,
        'subject_id' => Subject::factory()->create()->id,
    ]);
    $adminProfile = TeacherProfile::factory()->create(['user_id' => $admin->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'teachers')
        ->assertSet('deleteTeacherUsers', false)
        ->assertSee('Elimina anche gli account utente associati')
        ->set('deleteTeacherUsers', true)
        ->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Docenti: 1 record eliminati; 4 non eliminabili perché collegati ad altri dati. Account utente eliminati: 1.');

    $this->assertModelMissing($freeTeacher);
    $this->assertDatabaseMissing('users', ['id' => $freeTeacher->user_id]);
    $this->assertDatabaseMissing('model_has_roles', ['model_type' => $freeTeacher->user->getMorphClass(), 'model_id' => $freeTeacher->user_id]);
    foreach ([$multiRole, $linkedUser, $linkedProfile, $adminProfile] as $teacher) {
        $this->assertModelExists($teacher);
        $this->assertDatabaseHas('users', ['id' => $teacher->user_id]);
    }
    $this->assertModelExists($activity);
});

it('resets the account deletion option between confirmations and other table types', function () {
    $admin = importAdmin();
    $teacher = TeacherProfile::factory()->create();
    Category::factory()->create();
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'teachers')
        ->set('deleteTeacherUsers', true)
        ->set('showEmptyModal', false)
        ->call('confirmEmpty', 'categories')
        ->assertSet('deleteTeacherUsers', false)
        ->assertDontSee('Elimina anche gli account utente associati')
        ->set('deleteTeacherUsers', true)
        ->call('emptyTable');

    $component->call('confirmEmpty', 'teachers')
        ->assertSet('deleteTeacherUsers', false)
        ->call('emptyTable');

    $this->assertModelMissing($teacher);
    $this->assertDatabaseHas('users', ['id' => $teacher->user_id]);
});

it('preserves teachers whose users have other profiles, permissions or authentication data', function () {
    $admin = importAdmin();
    $withStudentProfile = TeacherProfile::factory()->create();
    StudentProfile::factory()->create(['user_id' => $withStudentProfile->user_id]);
    $withPermission = TeacherProfile::factory()->create();
    $withPermission->user->givePermissionTo('users.view');
    $withSession = TeacherProfile::factory()->create();
    DB::table('sessions')->insert([
        'id' => 'teacher-session',
        'user_id' => $withSession->user_id,
        'payload' => '',
        'last_activity' => 1,
    ]);
    $withReset = TeacherProfile::factory()->create();
    DB::table('password_reset_tokens')->insert([
        'email' => $withReset->user->email,
        'token' => 'reset-token',
    ]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'teachers')
        ->set('deleteTeacherUsers', true)
        ->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Docenti: 0 record eliminati; 4 non eliminabili perché collegati ad altri dati. Account utente eliminati: 0.');

    foreach ([$withStudentProfile, $withPermission, $withSession, $withReset] as $teacher) {
        $this->assertModelExists($teacher);
        $this->assertDatabaseHas('users', ['id' => $teacher->user_id]);
    }
});

it('deletes eligible teacher accounts across multiple batches', function () {
    $admin = importAdmin();
    TeacherProfile::factory()->count(201)->create();

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('confirmEmpty', 'teachers')
        ->set('deleteTeacherUsers', true)
        ->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Docenti: 201 record eliminati; 0 non eliminabili perché collegati ad altri dati. Account utente eliminati: 201.');

    $this->assertDatabaseCount('teacher_profiles', 0);
    $this->assertDatabaseCount('users', 1);
    $this->assertModelExists($admin);
});

it('previews and imports valid categories, updates existing entries and reports invalid rows', function () {
    $admin = importAdmin();
    Category::create(['internal_id' => 'AR1', 'description' => 'Vecchia']);
    $file = importCsv("\xEF\xBB\xBFID_cat_corso;descrizione\nAR1;ARTE\nAR2;MUSICA\nAR3;\nAR2;DUPLICATO\n");

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'categories')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('Controllo completato con errori')
        ->assertSee('2 validi')
        ->assertSee('2 con errori')
        ->assertSee('Record 4')
        ->assertSee('Record 5');

    $this->assertDatabaseHas('categories', ['internal_id' => 'AR1', 'description' => 'Vecchia']);
    $this->assertDatabaseMissing('categories', ['internal_id' => 'AR2']);

    $component->call('import')->assertSee('Importazione completata con scarti')->assertSee('1 inseriti')->assertSee('1 aggiornati')->assertSee('2 scartati');

    $this->assertDatabaseHas('categories', ['internal_id' => 'AR1', 'description' => 'ARTE']);
    $this->assertDatabaseHas('categories', ['internal_id' => 'AR2', 'description' => 'MUSICA']);
    $this->assertDatabaseMissing('categories', ['internal_id' => 'AR3']);
});

it('rejects wrong headers and does not import before confirmation', function () {
    $admin = importAdmin();

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'categories')
        ->set('file', importCsv("wrong;descrizione\nAR1;Arte\n"))
        ->call('checkFile')
        ->assertHasErrors('file')
        ->assertSee('Impossibile controllare il file')
        ->assertSee('Intestazione non valida')
        ->call('import')
        ->assertForbidden();

    $this->assertDatabaseCount('categories', 0);
});

it('shows the current phase and successful outcomes throughout the import', function () {
    $admin = importAdmin();
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'categories');
    $currentPhase = function () use ($component): string {
        $document = new DOMDocument;
        $document->loadHTML($component->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        return $xpath->query("//nav[@aria-label=\"Fasi dell'importazione\"][1]//li[@aria-current='step']")->item(0)->textContent;
    };

    expect($currentPhase())->toContain('Selezione')->toContain('In corso');

    $component->set('file', importCsv("ID_cat_corso;descrizione\nAR1;Arte\n"))
        ->call('checkFile')
        ->assertSee('Controllo completato senza errori');

    expect($currentPhase())->toContain('Controllo')->toContain('In corso');

    $component->call('import')->assertSee('Importazione completata con successo');

    expect($currentPhase())->toContain('Riepilogo')->toContain('In corso');
    $this->assertDatabaseHas('categories', ['internal_id' => 'AR1', 'description' => 'Arte']);
});

it('explains when no records can be imported', function () {
    $admin = importAdmin();

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'categories')
        ->set('file', importCsv("ID_cat_corso;descrizione\nAR1;\n"))
        ->call('checkFile')
        ->assertSee('Nessun record valido da importare')
        ->assertSee('Record 2');

    $this->assertDatabaseCount('categories', 0);
});

it('maps classroom values and rejects unknown legacy values', function () {
    $admin = importAdmin();

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'classrooms')
        ->set('file', importCsv("ID_aula;Descrizione;Capienza;Piano;Edificio;Tipo_aula\nT_01;1P;25;terra;base;N\nT_02;2P;25;terra;ignoto;N\n"))
        ->call('checkFile')
        ->assertSee('1 validi')
        ->assertSee('Record 3')
        ->call('import')
        ->assertSee('1 inseriti')
        ->assertSee('1 scartati');

    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_01', 'capacity' => 25, 'building' => 'sede centrale', 'type' => 'aula']);
    $this->assertDatabaseMissing('classrooms', ['internal_id' => 'T_02']);
});

it('imports classroom type codes for classrooms and both course types', function (string $upper, string $lower, string $expected) {
    $admin = importAdmin();
    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'classrooms')
        ->set('file', importCsv("ID_aula;Descrizione;Capienza;Piano;Edificio;Tipo_aula\nT_01;Aula;25;terra;base;$upper\nT_02;Aula;25;terra;base;$lower\n"))
        ->call('checkFile')->assertSee('2 validi')
        ->call('import')->assertSee('2 inseriti');
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_01', 'type' => $expected]);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_02', 'type' => $expected]);

    $header = "ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n";
    foreach (['enrichment-activities' => 'P', 'remedial-activities' => 'R'] as $type => $code) {
        $row = implode(';', [$code, $code, '', 'Corso', '', '', 'NO', '', '', '', '', '', '', '', $upper, '', '']);
        Livewire::actingAs($admin)->test('pages::imports.index')
            ->call('selectType', $type)
            ->set('file', importCsv($header.$row."\n"))
            ->call('checkFile')->assertSee('1 validi')
            ->call('import')->assertSee('1 inseriti');
        $this->assertDatabaseHas('activities', ['internal_id' => $code, 'classroom_type' => $expected]);
    }

    $activity = Activity::where('internal_id', 'P')->firstOrFail();
    $this->assertDatabaseHas('enrichment_activities', ['activity_id' => $activity->id, 'external' => false]);
})->with([
    ['E', 'e', 'esterno'],
    ['B', 'b', 'biblioteca'],
]);

it('imports both the new gym and existing gym buildings', function () {
    $admin = importAdmin();
    $file = importCsv("ID_aula;Descrizione;Capienza;Piano;Edificio;Tipo_aula\n"
        ."T_01;Aula 1;25;terra;palestra nuova;N\n"
        ."T_02;Aula 2;25;terra;palestra;N\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'classrooms')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('2 validi')
        ->call('import')
        ->assertSee('2 inseriti');

    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_01', 'building' => 'palestra nuova']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_02', 'building' => 'palestra']);
});

it('imports classroom type A as altro and rejects unknown types', function () {
    $admin = importAdmin();
    $file = importCsv("ID_aula;Descrizione;Capienza;Piano;Edificio;Tipo_aula\n"
        ."T_01;Aula 1;25;terra;base;A\n"
        ."T_02;Aula 2;25;terra;base;altro\n"
        ."T_03;Aula 3;25;terra;base;X\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'classrooms')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('2 validi')
        ->assertSee('Record 4')
        ->call('import')
        ->assertSee('2 inseriti')
        ->assertSee('1 scartati');

    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_01', 'type' => 'altro']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_02', 'type' => 'altro']);
    $this->assertDatabaseMissing('classrooms', ['internal_id' => 'T_03']);
});

it('imports laboratory classroom type codes', function () {
    $admin = importAdmin();
    $file = importCsv("ID_aula;Descrizione;Capienza;Piano;Edificio;Tipo_aula\n"
        ."T_01;Aula 1;25;terra;base;l1\n"
        ."T_02;Aula 2;25;terra;base;L1\n"
        ."T_03;Aula 3;25;terra;base;l2\n"
        ."T_04;Aula 4;25;terra;base;L2\n"
        ."T_05;Aula 5;25;terra;base;L3\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'classrooms')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('4 validi')
        ->assertSee('Record 6')
        ->call('import')
        ->assertSee('4 inseriti')
        ->assertSee('1 scartati');

    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_01', 'type' => 'laboratorio informatica']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_02', 'type' => 'laboratorio informatica']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_03', 'type' => 'laboratorio scienze']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_04', 'type' => 'laboratorio scienze']);
    $this->assertDatabaseMissing('classrooms', ['internal_id' => 'T_05']);
});

it('imports auditorium and gym classroom type codes', function () {
    $admin = importAdmin();
    $file = importCsv("ID_aula;Descrizione;Capienza;Piano;Edificio;Tipo_aula\n"
        ."T_01;Aula 1;25;terra;base;M\n"
        ."T_02;Aula 2;25;terra;base;p1\n"
        ."T_03;Aula 3;25;terra;base;p2\n"
        ."T_04;Aula 4;25;terra;base;p3\n"
        ."T_05;Aula 5;25;terra;base;P4\n"
        ."T_06;Aula 6;25;terra;base;palestra vecchia\n"
        ."T_07;Aula 7;25;terra;base;palestra\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'classrooms')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('6 validi')
        ->assertSee('Record 6')
        ->call('import')
        ->assertSee('6 inseriti')
        ->assertSee('1 scartati');

    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_01', 'type' => 'aula magna']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_02', 'type' => 'palestra nuova']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_03', 'type' => 'palestra vecchia']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_04', 'type' => 'palestrina']);
    $this->assertDatabaseMissing('classrooms', ['internal_id' => 'T_05']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_06', 'type' => 'palestra vecchia']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_07', 'type' => 'palestra vecchia']);
    expect(Classroom::where('internal_id', 'T_03')->firstOrFail()->type->label())->toBe('Palestra Vecchia');
});

it('imports classroom floor labels and rejects unknown floors', function () {
    $admin = importAdmin();
    $file = importCsv("ID_aula;Descrizione;Capienza;Piano;Edificio;Tipo_aula\n"
        ."T_01;Aula 1;25; Piano Terra ;base;N\n"
        ."T_02;Aula 2;25;primo piano;base;N\n"
        ."T_03;Aula 3;25;SECONDO PIANO;base;N\n"
        ."T_04;Aula 4;25;Terzo Piano;base;N\n"
        ."T_05;Aula 5;25;Seminterrato;base;N\n"
        ."T_06;Aula 6;25;secondo;base;N\n"
        ."T_07;Aula 7;25;quarto piano;base;N\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'classrooms')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('6 validi')
        ->assertSee('Record 8')
        ->call('import')
        ->assertSee('6 inseriti')
        ->assertSee('1 scartati');

    foreach (['T_01' => 'terra', 'T_02' => 'primo', 'T_03' => 'secondo', 'T_04' => 'terzo', 'T_05' => 'seminterrato', 'T_06' => 'secondo'] as $id => $floor) {
        $this->assertDatabaseHas('classrooms', ['internal_id' => $id, 'floor' => $floor]);
    }
    $this->assertDatabaseMissing('classrooms', ['internal_id' => 'T_07']);
});

it('imports officina informatica as the officina floor', function () {
    $admin = importAdmin();
    $file = importCsv("ID_aula;Descrizione;Capienza;Piano;Edificio;Tipo_aula\n"
        ."T_01;Aula 1;25; OFFICINA INFORMATICA ;base;N\n"
        ."T_02;Aula 2;25;officina;base;N\n"
        ."T_03;Aula 3;25;officina sconosciuta;base;N\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'classrooms')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('2 validi')
        ->assertSee('Record 4')
        ->call('import')
        ->assertSee('2 inseriti')
        ->assertSee('1 scartati');

    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_01', 'floor' => 'officina']);
    $this->assertDatabaseHas('classrooms', ['internal_id' => 'T_02', 'floor' => 'officina']);
    $this->assertDatabaseMissing('classrooms', ['internal_id' => 'T_03']);
});

it('rejects the old department csv format with a coordinator column', function () {
    $admin = importAdmin();

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'departments')
        ->assertSee('id_dipartimento;descrizione')
        ->set('file', importCsv("ID_dipartimento;Descrizione;id_doc_coord\nDip9;SCIENZE MOTORIE;D091\n"))
        ->call('checkFile')
        ->assertHasErrors('file')
        ->assertSee('Intestazione non valida');

    $this->assertDatabaseMissing('departments', ['internal_id' => 'Dip9']);
});

it('rechecks subject references at confirmation and skips those that no longer exist', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'Dip12']);
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'subjects')
        ->set('file', importCsv("ID_materia;descrizione;id_dipartimento\nMATE;MATEMATICA;Dip12\n"))
        ->call('checkFile')
        ->assertSee('1 validi');

    $department->delete();
    $component->call('import')->assertSee('Nessun record importato')->assertSee('1 scartati');

    $this->assertDatabaseMissing('subjects', ['internal_id' => 'MATE']);
});

it('imports subjects linked to existing departments', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'Dip12']);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'subjects')
        ->set('file', importCsv("ID_materia;descrizione;id_dipartimento\nMATE;MATEMATICA;Dip12\n"))
        ->call('checkFile')
        ->call('import')
        ->assertSee('1 inseriti');

    $this->assertDatabaseHas('subjects', ['internal_id' => 'MATE', 'department_id' => $department->id]);
});

it('imports enrichment and reinforcement courses with their references and fields', function () {
    $admin = importAdmin();
    $category = Category::factory()->create(['internal_id' => 'CAT']);
    $subject = Subject::factory()->create(['internal_id' => 'MAT']);
    $teacher = TeacherProfile::factory()->create(['internal_id' => 'D1']);
    $secondTeacher = TeacherProfile::factory()->create(['internal_id' => 'D2']);
    $file = importCsv("ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n"
        ."C1;P;CAT;Arte;Descrizione;triennio;1;;;informatica;3;D1;D2;24;L1;4;Nota\n"
        ."C2;R;;Matematica;Ripasso;biennio;;MAT;2;afm;2;D2;;18;aula;6;Avviso\n");

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'enrichment-activities')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('1 validi')
        ->assertSee('Il tipo di corso non corrisponde all’importazione selezionata.');
    $this->assertDatabaseMissing('activities', ['internal_id' => 'C1']);
    $component->call('import')->assertSee('1 inseriti')->assertSee('1 scartati');
    $this->assertDatabaseMissing('activities', ['internal_id' => 'C2']);
    $component->call('backToList')->call('selectType', 'remedial-activities')
        ->set('file', $file)->call('checkFile')
        ->assertSee('1 validi')
        ->assertSee('Il tipo di corso non corrisponde all’importazione selezionata.')
        ->call('import')->assertSee('1 inseriti')->assertSee('1 scartati');

    $enrichment = Activity::where('internal_id', 'C1')->firstOrFail();
    $reinforcement = Activity::where('internal_id', 'C2')->firstOrFail();
    $this->assertDatabaseHas('activities', [
        'id' => $enrichment->id, 'title' => 'Arte', 'description' => 'Descrizione',
        'activity_type' => 'potenziamento', 'user_id' => $teacher->user_id, 'secondary_user_id' => $secondTeacher->user_id,
        'track_group' => 'triennio', 'track' => 'informatica', 'repetitions' => 3,
        'max_students' => 24, 'classroom_type' => 'laboratorio informatica', 'duration' => 4, 'note' => 'Nota',
    ]);
    $this->assertDatabaseHas('enrichment_activities', ['activity_id' => $enrichment->id, 'category_id' => $category->id, 'external' => true]);
    $this->assertDatabaseHas('activities', [
        'id' => $reinforcement->id, 'activity_type' => 'rinforzo', 'user_id' => $secondTeacher->user_id,
        'secondary_user_id' => null, 'track_group' => 'biennio', 'track' => 'afm', 'repetitions' => 2,
        'max_students' => 18, 'classroom_type' => 'aula', 'duration' => 6, 'note' => 'Avviso',
    ]);
    $this->assertDatabaseHas('remedial_activities', ['activity_id' => $reinforcement->id, 'subject_id' => $subject->id, 'year' => 2]);
    expect($reinforcement->activity_type->label())->toBe('Rinforzo');
});

it('imports SI and NO as boolean external values and rejects unknown values', function () {
    $admin = importAdmin();
    $header = "ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n";
    $rows = [];
    foreach (['C1' => 'SI', 'C2' => 'NO', 'C3' => 'si', 'C4' => 'no', 'C5' => '', 'C6' => 'forse'] as $id => $external) {
        $rows[] = implode(';', [$id, 'P', '', 'Titolo', '', '', $external, ...array_fill(0, 10, '')]);
    }

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'enrichment-activities')
        ->set('file', importCsv($header.implode("\n", $rows)."\n"))
        ->call('checkFile')->assertSee('5 validi')->assertSee('1 con errori')
        ->call('import')->assertSee('5 inseriti')->assertSee('1 scartati');

    foreach (['C1' => true, 'C2' => false, 'C3' => true, 'C4' => false, 'C5' => null] as $id => $expected) {
        $activity = Activity::where('internal_id', $id)->firstOrFail();
        $this->assertDatabaseHas('enrichment_activities', ['activity_id' => $activity->id, 'external' => $expected]);
    }
    $this->assertDatabaseMissing('activities', ['internal_id' => 'C6']);
});

it('imports economico and tecnologico as course tracks, not recipient groups', function (string $type, string $code) {
    $admin = importAdmin();
    $header = "ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n";
    $rows = [];
    foreach ([
        ['C1', 'biennio', 'economico'],
        ['C2', 'triennio', 'tecnologico'],
        ['C3', 'economico', ''],
        ['C4', 'tecnologico', ''],
    ] as [$id, $group, $track]) {
        $rows[] = implode(';', [$id, $code, '', 'Corso', '', $group, '', '', '', $track, '', '', '', '', '', '', '']);
    }

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', $type)
        ->set('file', importCsv($header.implode("\n", $rows)."\n"))
        ->call('checkFile')->assertSee('2 validi')->assertSee('2 con errori')
        ->call('import')->assertSee('2 inseriti')->assertSee('2 scartati');

    $economic = Activity::where('internal_id', 'C1')->firstOrFail();
    $technical = Activity::where('internal_id', 'C2')->firstOrFail();
    expect($economic->track)->toBe(Track::ECONOMICO)
        ->and($economic->track_group)->toBe(TrackGroup::BIENNIO)
        ->and($technical->track)->toBe(Track::TECNOLOGICO)
        ->and($technical->track_group)->toBe(TrackGroup::TRIENNIO);
    $this->assertDatabaseMissing('activities', ['internal_id' => 'C3']);
    $this->assertDatabaseMissing('activities', ['internal_id' => 'C4']);
})->with([
    ['enrichment-activities', 'P'],
    ['remedial-activities', 'R'],
]);

it('maps ITC and ITT course tracks without changing recipient groups', function (string $type, string $code) {
    $admin = importAdmin();
    $header = "ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n";
    $rows = [];
    foreach ([['C1', 'biennio', 'ITC'], ['C2', 'triennio', 'itt'], ['C3', '', 'ITX']] as [$id, $group, $track]) {
        $rows[] = implode(';', [$id, $code, '', 'Corso', '', $group, '', '', '', $track, '', '', '', '', '', '', '']);
    }

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', $type)
        ->set('file', importCsv($header.implode("\n", $rows)."\n"))
        ->call('checkFile')->assertSee('2 validi')->assertSee('1 con errori')
        ->call('import')->assertSee('2 inseriti')->assertSee('1 scartati');

    $economic = Activity::where('internal_id', 'C1')->firstOrFail();
    $technical = Activity::where('internal_id', 'C2')->firstOrFail();
    expect($economic->track)->toBe(Track::ECONOMICO)
        ->and($economic->track_group)->toBe(TrackGroup::BIENNIO)
        ->and($technical->track)->toBe(Track::TECNOLOGICO)
        ->and($technical->track_group)->toBe(TrackGroup::TRIENNIO);
    $this->assertDatabaseMissing('activities', ['internal_id' => 'C3']);
})->with([
    ['enrichment-activities', 'P'],
    ['remedial-activities', 'R'],
]);

it('imports abbreviated tracks in both activity types', function (string $type, string $code) {
    $admin = importAdmin();
    $header = "ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n";
    $tracks = ['ECO' => Track::ECONOMICO, 'TUR' => Track::TURISTICO, 'inf' => Track::INFORMATICA, 'GRA' => Track::GRAFICA, 'ELE' => Track::ELETTRONICA, 'MEC' => Track::MECCATRONICA];
    $rows = [];
    foreach (array_keys($tracks) as $abbreviation) {
        $rows[] = implode(';', [$abbreviation, $code, '', 'Corso', '', 'biennio', '', '', '', $abbreviation, '', '', '', '', '', '', '']);
    }

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', $type)
        ->set('file', importCsv($header.implode("\n", $rows)."\n"))
        ->call('checkFile')->assertSee('6 validi')
        ->call('import')->assertSee('6 inseriti');

    foreach ($tracks as $abbreviation => $track) {
        $activity = Activity::where('internal_id', $abbreviation)->firstOrFail();
        expect($activity->track)->toBe($track)
            ->and($activity->track_group)->toBe(TrackGroup::BIENNIO);
    }
})->with([
    ['enrichment-activities', 'P'],
    ['remedial-activities', 'R'],
]);

it('imports economic and technological school class track codes', function () {
    $admin = importAdmin();

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'school-classes')
        ->set('file', importCsv("id_classe;indirizzo\n1A;ECO\n1B;TEC\n"))
        ->call('checkFile')->assertSee('2 validi')
        ->call('import')->assertSee('2 inseriti');

    expect(SchoolClass::where('internal_id', '1A')->firstOrFail()->track)->toBe(Track::ECONOMICO)
        ->and(SchoolClass::where('internal_id', '1B')->firstOrFail()->track)->toBe(Track::TECNOLOGICO);
});

it('updates courses and replaces the subtype when their type changes', function () {
    $admin = importAdmin();
    $existing = EnrichmentActivity::factory()->create(['external' => true]);
    $activity = $existing->activity;
    $subject = Subject::factory()->create(['internal_id' => 'MAT']);
    $file = importCsv("ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n"
        ."{$activity->internal_id};R;;Ripasso;;;;MAT;3;;;;;;;;\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'remedial-activities')->set('file', $file)->call('checkFile')
        ->assertSee('1 validi')->call('import')->assertSee('1 aggiornati');

    $this->assertDatabaseHas('activities', ['id' => $activity->id, 'title' => 'Ripasso', 'activity_type' => 'rinforzo', 'description' => null, 'max_students' => 20, 'duration' => 2, 'classroom_type' => 'aula']);
    $this->assertDatabaseMissing('enrichment_activities', ['id' => $existing->id]);
    $this->assertDatabaseHas('remedial_activities', ['activity_id' => $activity->id, 'subject_id' => $subject->id, 'year' => 3]);

    $category = Category::factory()->create(['internal_id' => 'CAT']);
    $file = importCsv("ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n"
        ."{$activity->internal_id};P;CAT;Arte;;;false;;;;;;;;;;\n");
    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'enrichment-activities')->set('file', $file)->call('checkFile')
        ->assertSee('1 validi')->call('import')->assertSee('1 aggiornati');
    $this->assertDatabaseMissing('remedial_activities', ['activity_id' => $activity->id]);
    $this->assertDatabaseHas('enrichment_activities', ['activity_id' => $activity->id, 'category_id' => $category->id, 'external' => false]);
});

it('rejects invalid course values and rechecks references at confirmation', function () {
    $admin = importAdmin();
    $category = Category::factory()->create(['internal_id' => 'CAT']);
    $file = importCsv("ID_Corso;Tipo_corso;Id_cat_corso;Titolo;Descrizione;Destinatari;Esterno;id_materia;anno;indirizzo;prog_rip;id_docente;id_docente2;max_iscritti;tipo_aula;durata_totale;note_pub\n"
        ."C1;P;CAT;Arte;;;;; ;;;;;;;;\n"
        ."C2;X;;Errore;;;;;;;;;;;;;\n"
        ."C3;R;;Errore;;;;MISSING;;;;;;;;;\n"
        ."C4;P;;Errore;;sconosciuto;;;;;;;;;;;\n"
        ."C5;P;;Errore;;;;;;;;D999;;;;;\n");

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'enrichment-activities')->set('file', $file)->call('checkFile')
        ->assertSee('1 validi')->assertSee('4 con errori')
        ->assertDontSee('Numero di colonne non valido.')
        ->assertSee('Il docente indicato non esiste.')
        ->assertSee('Il tipo di corso non corrisponde all’importazione selezionata.');

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'remedial-activities')->set('file', $file)->call('checkFile')
        ->assertSee('La materia indicata non esiste.');

    $category->delete();
    $component->call('import')->assertSee('Nessun record importato')->assertSee('5 scartati');
    $this->assertDatabaseCount('activities', 0);
});

it('counts and empties each course type independently', function () {
    $admin = importAdmin();
    $enrichment = Activity::factory()->create(['activity_type' => ActivityType::ENRICHMENT]);
    $linkedEnrichment = EnrichmentActivity::factory()->create();
    $reinforcement = Activity::factory()->count(2)->create(['activity_type' => ActivityType::REMEDIAL]);

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->assertViewHas('types', fn (array $types) => $types['enrichment-activities']['count'] === 2 && $types['remedial-activities']['count'] === 2)
        ->call('confirmEmpty', 'enrichment-activities')
        ->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Corsi di potenziamento: 1 record eliminati; 1 non eliminabili perché collegati ad altri dati.');

    $this->assertModelMissing($enrichment);
    $this->assertModelExists($linkedEnrichment->activity);
    foreach ($reinforcement as $activity) {
        $this->assertModelExists($activity);
    }

    $component->call('confirmEmpty', 'remedial-activities')
        ->call('emptyTable')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['text'] === 'Corsi di rinforzo: 2 record eliminati; 0 non eliminabili perché collegati ad altri dati.');
    $this->assertModelExists($linkedEnrichment->activity);
    foreach ($reinforcement as $activity) {
        $this->assertModelMissing($activity);
    }
});

it('imports school class codes and links existing classes without an internal id', function () {
    $admin = importAdmin();
    $existing = SchoolClass::factory()->create(['internal_id' => '1A', 'description' => '1A', 'year' => 1, 'section' => 'A', 'track' => 'afm']);
    $unlinked = SchoolClass::factory()->create(['internal_id' => null, 'description' => 'Classe 2B', 'year' => 2, 'section' => 'B']);
    $student = StudentProfile::factory()->create(['school_class_id' => $unlinked->id]);
    $file = importCsv("id_classe;indirizzo\n1A;ELE\n2b;MEC\n3C;INF\n4D;AFM\n5E;RIM\n1F;TUR\n2G;GRA\n");

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'school-classes')
        ->assertSee('id_classe;indirizzo')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('7 validi');

    $this->assertDatabaseHas('school_classes', ['id' => $existing->id, 'track' => 'afm']);
    $this->assertDatabaseHas('school_classes', ['id' => $unlinked->id, 'internal_id' => null]);

    $component->call('import')->assertSee('5 inseriti')->assertSee('2 aggiornati');

    $this->assertDatabaseHas('school_classes', ['id' => $existing->id, 'internal_id' => '1A', 'description' => '1A', 'year' => 1, 'section' => 'A', 'track' => 'elettronica']);
    $this->assertDatabaseHas('school_classes', ['id' => $unlinked->id, 'internal_id' => '2B', 'description' => '2B', 'year' => 2, 'section' => 'B', 'track' => 'meccatronica']);
    $this->assertDatabaseHas('student_profiles', ['id' => $student->id, 'school_class_id' => $unlinked->id]);
    foreach (['3C' => 'informatica', '4D' => 'afm', '5E' => 'rim', '1F' => 'turistico', '2G' => 'grafica'] as $id => $track) {
        $this->assertDatabaseHas('school_classes', ['internal_id' => $id, 'description' => $id, 'track' => $track]);
    }
});

it('reports invalid, duplicate and conflicting school class records', function () {
    $admin = importAdmin();
    $existing = SchoolClass::factory()->create(['internal_id' => 'OLD', 'description' => 'Classe 3A', 'year' => 3, 'section' => 'A']);
    $descriptionConflict = SchoolClass::factory()->create(['internal_id' => null, 'description' => '4A', 'year' => 4, 'section' => 'B']);
    $file = importCsv("id_classe;indirizzo\n1A;inf\n1a;ELE\n6A;INF\n2AB;AFM\n2A;XYZ\n3A;INF\n4A;INF\n5B;\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'school-classes')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('1 validi')
        ->assertSee('7 con errori')
        ->assertSee('Record 3')
        ->assertSee('Record 7')
        ->assertSee('Record 8')
        ->call('import')
        ->assertSee('1 inseriti')
        ->assertSee('7 scartati');

    $this->assertDatabaseHas('school_classes', ['internal_id' => '1A', 'track' => 'informatica']);
    $this->assertDatabaseHas('school_classes', ['id' => $existing->id, 'internal_id' => 'OLD', 'description' => 'Classe 3A']);
    $this->assertDatabaseHas('school_classes', ['id' => $descriptionConflict->id, 'description' => '4A']);
    $this->assertDatabaseMissing('school_classes', ['internal_id' => '3A']);
    $this->assertDatabaseMissing('school_classes', ['internal_id' => '4A']);
});

it('rechecks school class conflicts before importing', function () {
    $admin = importAdmin();
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'school-classes')
        ->set('file', importCsv("id_classe;indirizzo\n1A;INF\n"))
        ->call('checkFile')
        ->assertSee('1 validi');

    $existing = SchoolClass::factory()->create(['internal_id' => 'OLD', 'description' => 'Classe 1A', 'year' => 1, 'section' => 'A']);
    $component->call('import')->assertSee('Nessun record importato')->assertSee('1 scartati');

    $this->assertDatabaseHas('school_classes', ['id' => $existing->id, 'internal_id' => 'OLD']);
    $this->assertDatabaseMissing('school_classes', ['internal_id' => '1A']);
});

it('imports teacher users and profiles with their related records', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'INF']);
    $responsibleDepartment = Department::factory()->create(['internal_id' => 'ELE']);
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '1A']);
    $file = importCsv("ID_docente;Email;COGNOME ;NOME;CF;Data_nascita;ID_dipartimento;Ruolo;Indeterminato;id_classe_coord;id_resp_dip;no_prima ora;ore_servizio\n"
        ."D1;docente@example.test;Rossi;Anna;IGNORATO;non valida;INF;DOCENTE;true;1A;ELE;true;18\n"
        ."D2;itp@example.test;Verdi;Luca;;;INF;ITP;false;;;0;12\n"
        ."D3;altro@example.test;Bianchi;Sara;;;INF;;;;;;\n");

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'teachers')
        ->assertSee('id_docente;email;cognome;nome;cf;data_nascita;id_dipartimento;ruolo;indeterminato;id_classe_coord;id_resp_dip;no_prima ora;ore_servizio')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('3 validi');

    $this->assertDatabaseMissing('users', ['email' => 'docente@example.test']);
    $component->call('import')->assertSee('3 inseriti');

    $user = User::where('email', 'docente@example.test')->firstOrFail();
    expect($user->hasRole('teacher'))->toBeTrue();
    $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Anna', 'surname' => 'Rossi', 'password' => null]);
    $this->assertDatabaseHas('teacher_profiles', ['user_id' => $user->id, 'internal_id' => 'D1', 'department_id' => $department->id, 'coordinator_class_id' => $schoolClass->id, 'responsible_department_id' => $responsibleDepartment->id, 'job' => 'docente', 'contract' => 'indeterminato', 'no_first_hour' => true, 'hours' => 18]);
    $itp = User::where('email', 'itp@example.test')->firstOrFail();
    $this->assertDatabaseHas('teacher_profiles', ['user_id' => $itp->id, 'job' => 'itp', 'contract' => 'determinato', 'no_first_hour' => false, 'hours' => 12]);
    $other = User::where('email', 'altro@example.test')->firstOrFail();
    $this->assertDatabaseHas('teacher_profiles', ['user_id' => $other->id, 'job' => null, 'contract' => null, 'no_first_hour' => false, 'hours' => null]);
});

it('updates teacher accounts and links existing users while preserving their other roles', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'INF']);
    $user = User::factory()->create(['email' => 'old@example.test', 'email_verified_at' => now()]);
    $user->assignRole('admin');
    $teacher = TeacherProfile::factory()->create(['user_id' => $user->id, 'internal_id' => 'D1', 'department_id' => $department->id, 'contract' => 'indeterminato', 'coordinator_class_id' => SchoolClass::factory()->create()->id, 'responsible_department_id' => $department->id, 'no_first_hour' => true, 'hours' => 18]);
    $existingUser = User::factory()->create(['email' => 'existing@example.test']);
    $file = importCsv("ID_docente;Email;COGNOME;NOME;CF;Data_nascita;ID_dipartimento;Ruolo;Indeterminato;id_classe_coord;id_resp_dip;no_prima ora;ore_servizio\n"
        ."D1;new@example.test;Rossi;Anna;;;INF;ITP;;;;;\n"
        ."D2;existing@example.test;Verdi;Luca;;;INF;docente;1;;;;\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'teachers')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('2 validi')
        ->call('import')
        ->assertSee('1 inseriti')
        ->assertSee('1 aggiornati');

    $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'new@example.test', 'name' => 'Anna', 'surname' => 'Rossi', 'email_verified_at' => null]);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $teacher->id, 'contract' => null, 'coordinator_class_id' => null, 'responsible_department_id' => null, 'no_first_hour' => true, 'hours' => null, 'job' => 'itp']);
    expect($user->fresh()->hasAllRoles(['admin', 'teacher']))->toBeTrue();
    expect($existingUser->fresh()->hasRole('teacher'))->toBeTrue();
    $this->assertDatabaseHas('teacher_profiles', ['user_id' => $existingUser->id, 'internal_id' => 'D2', 'contract' => 'indeterminato']);
});

it('rejects invalid teacher rows and conflicting accounts without modifying them', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'INF']);
    $teacher = TeacherProfile::factory()->create(['internal_id' => 'D1', 'department_id' => $department->id]);
    $other = User::factory()->create(['email' => 'other@example.test']);
    $student = StudentProfile::factory()->create();
    $studentEmail = $student->user->email;
    $file = importCsv("ID_docente;Email;COGNOME;NOME;CF;Data_nascita;ID_dipartimento;Ruolo;Indeterminato;id_classe_coord;id_resp_dip;no_prima ora;ore_servizio\n"
        ."D1;other@example.test;Rossi;Anna;;;INF;docente;true;;;;\n"
        ."D2;{$studentEmail};Verdi;Luca;;;INF;docente;true;;;;\n"
        ."D3;unknown@example.test;A;B;;;MISSING;docente;true;;;;\n"
        ."D4;bad@example.test;A;B;;;INF;docente;forse;;;;\n"
        ."D5;bad2@example.test;A;B;;;INF;docente;true;;;forse;18\n"
        ."D6;bad3@example.test;A;B;;;INF;docente;true;MISSING;;false;18\n"
        ."D7;bad4@example.test;A;B;;;INF;docente;true;;MISSING;false;18\n"
        ."D8;bad5@example.test;A;B;;;INF;docente;true;;;false;abc\n"
        ."D9;good@example.test;A;B;;;INF;docente;true;;;false;18\n"
        ."D10;GOOD@example.test;A;B;;;INF;docente;true;;;false;18\n"
        ."D11;badjob@example.test;A;B;;;INF;altro;true;;;false;18\n"
        ."D9;duplicate@example.test;A;B;;;INF;docente;true;;;false;18\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'teachers')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('1 validi')
        ->assertSee('11 con errori')
        ->call('import')
        ->assertSee('1 inseriti')
        ->assertSee('11 scartati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $teacher->id, 'user_id' => $teacher->user_id, 'internal_id' => 'D1']);
    $this->assertDatabaseMissing('teacher_profiles', ['user_id' => $other->id]);
    $this->assertDatabaseMissing('teacher_profiles', ['user_id' => $student->user_id]);
    $this->assertDatabaseMissing('users', ['email' => 'bad@example.test']);
    $this->assertDatabaseHas('users', ['email' => 'good@example.test']);
});

it('links a teacher profile without an internal id by its user email', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'INF']);
    $user = User::factory()->create(['email' => 'teacher@example.test']);
    $teacher = TeacherProfile::factory()->create(['user_id' => $user->id, 'internal_id' => null, 'department_id' => $department->id]);
    $file = importCsv("ID_docente;Email;COGNOME;NOME;CF;Data_nascita;ID_dipartimento;Ruolo;Indeterminato;id_classe_coord;id_resp_dip;no_prima ora;ore_servizio\n"
        ."D1;teacher@example.test;Rossi;Anna;;;INF;docente;false;;;true;18\n");

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'teachers')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('1 validi')
        ->call('import')
        ->assertSee('1 aggiornati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $teacher->id, 'user_id' => $user->id, 'internal_id' => 'D1', 'contract' => 'determinato']);
    expect($user->fresh()->hasRole('teacher'))->toBeTrue();
});

it('rechecks teacher account conflicts before importing', function () {
    $admin = importAdmin();
    Department::factory()->create(['internal_id' => 'INF']);
    $teacher = TeacherProfile::factory()->create(['internal_id' => 'D1']);
    $file = importCsv("ID_docente;Email;COGNOME;NOME;CF;Data_nascita;ID_dipartimento;Ruolo;Indeterminato;id_classe_coord;id_resp_dip;no_prima ora;ore_servizio\n"
        ."D1;new@example.test;Rossi;Anna;;;INF;docente;true;;;;\n");
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'teachers')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('1 validi');

    $other = User::factory()->create(['email' => 'new@example.test']);
    $component->call('import')->assertSee('Nessun record importato')->assertSee('1 scartati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $teacher->id, 'user_id' => $teacher->user_id]);
    $this->assertDatabaseMissing('teacher_profiles', ['user_id' => $other->id]);
});

it('rechecks teacher department references before importing', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'INF']);
    $file = importCsv("ID_docente;Email;COGNOME;NOME;CF;Data_nascita;ID_dipartimento;Ruolo;Indeterminato;id_classe_coord;id_resp_dip;no_prima ora;ore_servizio\n"
        ."D1;teacher@example.test;Rossi;Anna;;;INF;docente;true;;;;\n");
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'teachers')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('1 validi');

    $department->delete();
    $component->call('import')->assertSee('Nessun record importato')->assertSee('1 scartati');

    $this->assertDatabaseMissing('users', ['email' => 'teacher@example.test']);
    $this->assertDatabaseMissing('teacher_profiles', ['internal_id' => 'D1']);
});

it('imports student users and profiles, ignoring unused fields', function () {
    $admin = importAdmin();
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '1A']);
    $file = importCsv("Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione\n"
        ."A1;alunno@example.test;Rossi;Anna;IGNORATO;non valida;1A;invalido;invalida\n");

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->assertSee('id alunno;email;cognome;nome;codice fiscale;data nascita;id_classe;anno corso;sezione')
        ->set('file', $file)
        ->call('checkFile')
        ->assertSee('1 validi');

    $this->assertDatabaseMissing('users', ['email' => 'alunno@example.test']);
    $component->call('import')->assertSee('1 inseriti');

    $user = User::where('email', 'alunno@example.test')->firstOrFail();
    expect($user->hasRole('student'))->toBeTrue();
    $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Anna', 'surname' => 'Rossi', 'password' => null]);
    $this->assertDatabaseHas('student_profiles', ['user_id' => $user->id, 'internal_id' => 'A1', 'school_class_id' => $schoolClass->id]);
});

it('updates student profiles by code and links existing accounts by email', function () {
    $admin = importAdmin();
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '2B']);
    $user = User::factory()->create(['email' => 'old-student@example.test', 'email_verified_at' => now()]);
    $user->assignRole('admin');
    $student = StudentProfile::factory()->create(['user_id' => $user->id, 'internal_id' => 'A1']);
    $existingUser = User::factory()->create(['email' => 'existing-student@example.test']);
    $existingPassword = $existingUser->password;
    $existingVerification = $existingUser->email_verified_at;
    $existingStudent = StudentProfile::factory()->create(['user_id' => $existingUser->id]);
    $accountWithoutProfile = User::factory()->create(['email' => 'account-student@example.test']);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->set('file', importCsv("Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione\n"
            ."A1;new-student@example.test;Rossi;Anna;;;2B;;\n"
            ."A2;existing-student@example.test;Verdi;Luca;;;2B;;\n"
            ."A3;account-student@example.test;Bianchi;Sara;;;2B;;\n"))
        ->call('checkFile')
        ->assertSee('3 validi')
        ->call('import')
        ->assertSee('1 inseriti')
        ->assertSee('2 aggiornati');

    $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'new-student@example.test', 'name' => 'Anna', 'surname' => 'Rossi', 'email_verified_at' => null]);
    $this->assertDatabaseHas('student_profiles', ['id' => $student->id, 'internal_id' => 'A1', 'school_class_id' => $schoolClass->id]);
    $this->assertDatabaseHas('student_profiles', ['id' => $existingStudent->id, 'internal_id' => 'A2', 'school_class_id' => $schoolClass->id]);
    $this->assertDatabaseHas('student_profiles', ['user_id' => $accountWithoutProfile->id, 'internal_id' => 'A3', 'school_class_id' => $schoolClass->id]);
    expect($user->fresh()->hasAllRoles(['admin', 'student']))->toBeTrue()
        ->and($existingUser->fresh()->hasRole('student'))->toBeTrue()
        ->and($accountWithoutProfile->fresh()->hasRole('student'))->toBeTrue()
        ->and($existingUser->fresh()->password)->toBe($existingPassword)
        ->and($existingUser->fresh()->email_verified_at->equalTo($existingVerification))->toBeTrue();
});

it('rejects invalid students, duplicate codes and emails, and conflicting accounts', function () {
    $admin = importAdmin();
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '1A']);
    $student = StudentProfile::factory()->create(['internal_id' => 'A1']);
    $other = User::factory()->create(['email' => 'other-student@example.test']);
    $teacher = TeacherProfile::factory()->create();
    $teacherEmail = $teacher->user->email;
    $otherStudent = StudentProfile::factory()->create(['internal_id' => 'OTHER']);
    $otherStudentEmail = $otherStudent->user->email;

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->set('file', importCsv("Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione\n"
            ."A1;other-student@example.test;Rossi;Anna;;;1A;;\n"
            ."A2;{$teacherEmail};Verdi;Luca;;;1A;;\n"
            ."A3;{$otherStudentEmail};Verdi;Luca;;;1A;;\n"
            ."A4;missing@example.test;A;B;;;MISSING;;\n"
            ."A5;invalid-email;A;B;;;1A;;\n"
            ."A6;good-student@example.test;A;B;;;1A;;\n"
            ."A7;GOOD-STUDENT@example.test;A;B;;;1A;;\n"
            ."A6;duplicate-student@example.test;A;B;;;1A;;\n"
            ."A8;no-class@example.test;A;B;;;;;\n"))
        ->call('checkFile')
        ->assertSee('1 validi')
        ->assertSee('8 con errori')
        ->call('import')
        ->assertSee('1 inseriti')
        ->assertSee('8 scartati');

    $this->assertDatabaseHas('student_profiles', ['id' => $student->id, 'user_id' => $student->user_id, 'internal_id' => 'A1']);
    $this->assertDatabaseHas('student_profiles', ['id' => $otherStudent->id, 'internal_id' => 'OTHER']);
    $this->assertDatabaseMissing('student_profiles', ['user_id' => $other->id]);
    $this->assertDatabaseMissing('student_profiles', ['user_id' => $teacher->user_id]);
    $this->assertDatabaseMissing('users', ['email' => 'missing@example.test']);
    $this->assertDatabaseHas('student_profiles', ['internal_id' => 'A6', 'school_class_id' => $schoolClass->id]);
});

it('rechecks student class references before importing', function () {
    $admin = importAdmin();
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '1A']);
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->set('file', importCsv("Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione\n"
            ."A1;student@example.test;Rossi;Anna;;;1A;;\n"))
        ->call('checkFile')
        ->assertSee('1 validi');

    $schoolClass->delete();
    $component->call('import')->assertSee('Nessun record importato')->assertSee('1 scartati');

    $this->assertDatabaseMissing('users', ['email' => 'student@example.test']);
    $this->assertDatabaseMissing('student_profiles', ['internal_id' => 'A1']);
});

it('rechecks student account conflicts before importing', function () {
    $admin = importAdmin();
    SchoolClass::factory()->create(['internal_id' => '1A']);
    $student = StudentProfile::factory()->create(['internal_id' => 'A1']);
    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->set('file', importCsv("Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione\n"
            ."A1;new-student@example.test;Rossi;Anna;;;1A;;\n"))
        ->call('checkFile')
        ->assertSee('1 validi');

    $other = User::factory()->create(['email' => 'new-student@example.test']);
    $component->call('import')->assertSee('Nessun record importato')->assertSee('1 scartati');

    $this->assertDatabaseHas('student_profiles', ['id' => $student->id, 'user_id' => $student->user_id]);
    $this->assertDatabaseMissing('student_profiles', ['user_id' => $other->id]);
});

it('reports case-insensitive duplicate account emails during student checks', function () {
    $admin = importAdmin();
    SchoolClass::factory()->create(['internal_id' => '1A']);
    User::factory()->create(['email' => 'duplicate@example.test']);
    User::factory()->create(['email' => 'DUPLICATE@example.test']);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->set('file', importCsv("Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione\n"
            ."A1;Duplicate@example.test;Rossi;Anna;;;1A;;\n"))
        ->call('checkFile')
        ->assertSee('0 validi')
        ->assertSee('associata a un altro utente')
        ->call('import')
        ->assertSee('1 scartati');

    $this->assertDatabaseMissing('student_profiles', ['internal_id' => 'A1']);
});

it('checks a maximum-size student file without querying each row', function () {
    $admin = importAdmin();
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '1A']);
    for ($i = 1; $i <= 5000; $i += 400) {
        $user = User::factory()->create(['email' => "student{$i}@example.test"]);
        StudentProfile::factory()->create(['user_id' => $user->id, 'internal_id' => "A{$i}", 'school_class_id' => $schoolClass->id]);
    }
    $rows = ['Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione'];
    for ($i = 1; $i <= 5000; $i++) {
        $rows[] = "A{$i};student{$i}@example.test;Rossi;Anna;;;1A;;";
    }

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->set('file', importCsv(implode("\n", $rows)));

    DB::flushQueryLog();
    DB::enableQueryLog();
    $component->call('checkFile')->assertSee('5000 validi');
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBeLessThan(130);
    $this->assertDatabaseCount('student_profiles', 13);
});

it('imports and reimports a maximum-size student file within the request limit', function () {
    $admin = importAdmin();
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '1A']);
    $nextClass = SchoolClass::factory()->create(['internal_id' => '2B']);
    $rows = ['Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione'];
    for ($i = 1; $i <= 5000; $i++) {
        $rows[] = "A{$i};student{$i}@example.test;Rossi;Anna;;;1A;;";
    }

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->set('file', importCsv(implode("\n", $rows)))
        ->call('checkFile');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $start = microtime(true);
    $component->call('import')->assertSee('5000 inseriti');
    $elapsed = microtime(true) - $start;
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($elapsed)->toBeLessThan(30.0)
        ->and($queryCount)->toBeLessThan(700);
    $this->assertDatabaseCount('student_profiles', 5000);
    $student = User::where('email', 'student5000@example.test')->firstOrFail();
    expect($student->hasRole('student'))->toBeTrue();
    $this->assertDatabaseHas('student_profiles', ['user_id' => $student->id, 'internal_id' => 'A5000', 'school_class_id' => $schoolClass->id]);

    $rows = [$rows[0]];
    for ($i = 1; $i <= 5000; $i++) {
        $rows[] = "A{$i};student{$i}@example.test;Verdi;Sara;;;2B;;";
    }
    $component->call('backToList')
        ->call('selectType', 'students')
        ->set('file', importCsv(implode("\n", $rows)))
        ->call('checkFile');
    DB::flushQueryLog();
    DB::enableQueryLog();
    $start = microtime(true);
    $component->call('import')->assertSee('5000 aggiornati');
    $elapsed = microtime(true) - $start;
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($elapsed)->toBeLessThan(30.0)
        ->and($queryCount)->toBeLessThan(700);
    $this->assertDatabaseCount('student_profiles', 5000);
    $this->assertDatabaseHas('users', ['id' => $student->id, 'name' => 'Sara', 'surname' => 'Verdi']);
    $this->assertDatabaseHas('student_profiles', ['user_id' => $student->id, 'school_class_id' => $nextClass->id]);
});

it('allows a later student to use an email freed earlier in the file', function () {
    $admin = importAdmin();
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '1A']);
    $user = User::factory()->create(['email' => 'old-student@example.test']);
    $student = StudentProfile::factory()->create(['user_id' => $user->id, 'internal_id' => 'A1', 'school_class_id' => $schoolClass->id]);
    $secondUser = User::factory()->create(['email' => 'second-student@example.test']);
    $secondStudent = StudentProfile::factory()->create(['user_id' => $secondUser->id, 'internal_id' => 'A2', 'school_class_id' => $schoolClass->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'students')
        ->set('file', importCsv("Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione\n"
            ."A1;new-student@example.test;Rossi;Anna;;;1A;;\n"
            ."A2;old-student@example.test;Verdi;Luca;;;1A;;\n"
            ."A3;second-student@example.test;Bianchi;Sara;;;1A;;\n"))
        ->call('checkFile')
        ->call('import')
        ->assertSee('1 inseriti')
        ->assertSee('2 aggiornati');

    $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'new-student@example.test']);
    $this->assertDatabaseHas('student_profiles', ['id' => $student->id, 'internal_id' => 'A1']);
    $this->assertDatabaseHas('users', ['id' => $secondUser->id, 'email' => 'old-student@example.test']);
    $this->assertDatabaseHas('student_profiles', ['id' => $secondStudent->id, 'internal_id' => 'A2']);
    $newUser = User::where('email', 'second-student@example.test')->firstOrFail();
    $this->assertDatabaseHas('student_profiles', ['user_id' => $newUser->id, 'internal_id' => 'A3']);
});

it('rolls back all student batches when an import exceeds the record limit', function () {
    importAdmin();
    SchoolClass::factory()->create(['internal_id' => '1A']);
    $rows = ['Id Alunno;email;Cognome;Nome;Codice Fiscale;Data Nascita;ID_Classe;Anno Corso;Sezione'];
    for ($i = 1; $i <= 5001; $i++) {
        $rows[] = "A{$i};student{$i}@example.test;Rossi;Anna;;;1A;;";
    }
    $file = importCsv(implode("\n", $rows));

    expect(fn () => app(CsvImportService::class)->process('students', $file->getRealPath(), true))
        ->toThrow(ValidationException::class);

    $this->assertDatabaseCount('student_profiles', 0);
    $this->assertDatabaseMissing('users', ['email' => 'student1@example.test']);
});

it('imports departments without changing existing coordinators', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'Dip9']);
    $existing = TeacherProfile::factory()->create(['responsible_department_id' => $department->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'departments')
        ->assertSee('id_dipartimento;descrizione')
        ->set('file', importCsv("ID_dipartimento;Descrizione\nDip9;SCIENZE\nDip2;LINGUE\nDip3;\n"))
        ->call('checkFile')
        ->assertSee('2 validi')
        ->assertSee('Record 4')
        ->call('import')
        ->assertSee('1 inseriti')
        ->assertSee('1 aggiornati')
        ->assertSee('1 scartati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $existing->id, 'responsible_department_id' => $department->id]);
    $this->assertDatabaseHas('departments', ['id' => $department->id, 'description' => 'SCIENZE']);
    $this->assertDatabaseHas('departments', ['internal_id' => 'Dip2', 'description' => 'LINGUE']);
    $this->assertDatabaseMissing('departments', ['internal_id' => 'Dip3']);
});

it('imports department coordinators by replacing, transferring and clearing assignments', function () {
    $admin = importAdmin();
    $target = Department::factory()->create(['internal_id' => 'A']);
    $source = Department::factory()->create(['internal_id' => 'B']);
    $toClear = Department::factory()->create(['internal_id' => 'C']);
    $untouched = Department::factory()->create(['internal_id' => 'D']);
    $previous = TeacherProfile::factory()->count(2)->create(['responsible_department_id' => $target->id]);
    $transferred = TeacherProfile::factory()->create(['internal_id' => 'D1', 'responsible_department_id' => $source->id]);
    $cleared = TeacherProfile::factory()->create(['responsible_department_id' => $toClear->id]);
    $other = TeacherProfile::factory()->create(['responsible_department_id' => $untouched->id]);

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->assertSeeInOrder(['Docenti', 'Coordinatori di dipartimento', 'Alunni'])
        ->call('selectType', 'department-coordinators')
        ->assertSee('id_dipartimento;id_doc_coord')
        ->set('file', importCsv("ID_dipartimento;id_doc_coord\nA;D1\nC;\n"))
        ->call('checkFile')
        ->assertSee('2 validi');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $transferred->id, 'responsible_department_id' => $source->id]);
    $component->call('import')->assertSee('2 aggiornati')->assertSee('0 scartati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $transferred->id, 'responsible_department_id' => $target->id]);
    foreach ($previous as $teacher) {
        $this->assertDatabaseHas('teacher_profiles', ['id' => $teacher->id, 'responsible_department_id' => null]);
    }
    $this->assertDatabaseHas('teacher_profiles', ['id' => $cleared->id, 'responsible_department_id' => null]);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $other->id, 'responsible_department_id' => $untouched->id]);
});

it('imports teaching assignments by internal ids and skips invalid or duplicate rows', function () {
    $admin = importAdmin();
    $teacher = TeacherProfile::factory()->create(['internal_id' => 'D1']);
    $schoolClass = SchoolClass::factory()->create(['internal_id' => '1A']);
    $otherClass = SchoolClass::factory()->create(['internal_id' => '2B']);
    $subject = Subject::factory()->create(['internal_id' => 'M1']);
    $teacher->teachingAssignments()->create(['school_class_id' => $schoolClass->id, 'subject_id' => $subject->id]);

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'assignments')
        ->assertSee('id_docente;id_classe;id_materia')
        ->set('file', importCsv("ID_docente;ID_classe;ID_materia\nD1;1A;M1\nD1;2B;M1\nD1;2B;M1\nXX;1A;M1\nD1;XX;M1\nD1;1A;XX\nD1;1A;\n"))
        ->call('checkFile')
        ->assertSee('2 validi')
        ->assertSee('5 con errori');

    $this->assertDatabaseCount('teaching_assignments', 1);
    $component->call('import')->assertSee('1 inseriti')->assertSee('1 aggiornati')->assertSee('5 scartati');

    $this->assertDatabaseCount('teaching_assignments', 2);
    $this->assertDatabaseHas('teaching_assignments', [
        'teacher_profile_id' => $teacher->id,
        'school_class_id' => $otherClass->id,
        'subject_id' => $subject->id,
    ]);
});

it('rejects unknown and duplicate department coordinator codes without changing invalid rows', function () {
    $admin = importAdmin();
    $target = Department::factory()->create(['internal_id' => 'A']);
    $other = Department::factory()->create(['internal_id' => 'B']);
    Department::factory()->create(['internal_id' => 'C']);
    $teacher = TeacherProfile::factory()->create(['internal_id' => 'D1']);
    $preserved = TeacherProfile::factory()->create(['internal_id' => 'D2', 'responsible_department_id' => $other->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'department-coordinators')
        ->set('file', importCsv("ID_dipartimento;id_doc_coord\nA;D1\nMISSING;D1\nB;MISSING\nC;D1\nA;D2\n;D2\n"))
        ->call('checkFile')
        ->assertSee('1 validi')
        ->assertSee('5 con errori')
        ->call('import')
        ->assertSee('1 aggiornati')
        ->assertSee('5 scartati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $teacher->id, 'responsible_department_id' => $target->id]);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $preserved->id, 'responsible_department_id' => $other->id]);
});

it('rechecks department coordinator references when confirming an import', function () {
    $admin = importAdmin();
    $target = Department::factory()->create(['internal_id' => 'A']);
    $deletedDepartment = Department::factory()->create(['internal_id' => 'B']);
    $existing = TeacherProfile::factory()->create(['responsible_department_id' => $target->id]);
    $deletedTeacher = TeacherProfile::factory()->create(['internal_id' => 'D1']);
    TeacherProfile::factory()->create(['internal_id' => 'D2']);

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'department-coordinators')
        ->set('file', importCsv("ID_dipartimento;id_doc_coord\nA;D1\nB;D2\n"))
        ->call('checkFile')
        ->assertSee('2 validi');

    $deletedTeacher->delete();
    $deletedDepartment->delete();
    $component->call('import')->assertSee('Nessun record importato')->assertSee('2 scartati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $existing->id, 'responsible_department_id' => $target->id]);
});

it('clears department coordinator assignments without deleting profiles or departments', function () {
    $admin = importAdmin();
    $firstDepartment = Department::factory()->create();
    $secondDepartment = Department::factory()->create();
    $firstCoordinator = TeacherProfile::factory()->create(['responsible_department_id' => $firstDepartment->id]);
    $secondCoordinator = TeacherProfile::factory()->create(['responsible_department_id' => $secondDepartment->id]);
    $unassignedTeacher = TeacherProfile::factory()->create(['responsible_department_id' => null]);

    $component = Livewire::actingAs($admin)->test('pages::imports.index')
        ->assertSeeHtml('wire:click="confirmClearDepartmentCoordinators"')
        ->call('confirmClearDepartmentCoordinators')
        ->assertSee('Rimuovi tutti i coordinatori di dipartimento?');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $firstCoordinator->id, 'responsible_department_id' => $firstDepartment->id]);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $secondCoordinator->id, 'responsible_department_id' => $secondDepartment->id]);

    $component->call('clearDepartmentCoordinators');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $firstCoordinator->id, 'responsible_department_id' => null]);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $secondCoordinator->id, 'responsible_department_id' => null]);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $unassignedTeacher->id, 'responsible_department_id' => null]);
    $this->assertModelExists($firstDepartment);
    $this->assertModelExists($secondDepartment);
    $this->assertModelExists($firstCoordinator);
    $this->assertModelExists($secondCoordinator);
});

it('can exchange coordinators between departments in one import', function () {
    $admin = importAdmin();
    $first = Department::factory()->create(['internal_id' => 'A']);
    $second = Department::factory()->create(['internal_id' => 'B']);
    $firstTeacher = TeacherProfile::factory()->create(['internal_id' => 'D1', 'responsible_department_id' => $first->id]);
    $secondTeacher = TeacherProfile::factory()->create(['internal_id' => 'D2', 'responsible_department_id' => $second->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'department-coordinators')
        ->set('file', importCsv("ID_dipartimento;id_doc_coord\nA;D2\nB;D1\n"))
        ->call('checkFile')
        ->assertSee('2 validi')
        ->call('import')
        ->assertSee('2 aggiornati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $firstTeacher->id, 'responsible_department_id' => $second->id]);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $secondTeacher->id, 'responsible_department_id' => $first->id]);
});

it('keeps the selected coordinator when reimporting an existing assignment', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'A']);
    $selected = TeacherProfile::factory()->create(['internal_id' => 'D1', 'responsible_department_id' => $department->id]);
    $other = TeacherProfile::factory()->create(['responsible_department_id' => $department->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'department-coordinators')
        ->set('file', importCsv("ID_dipartimento;id_doc_coord\nA;D1\n"))
        ->call('checkFile')
        ->call('import')
        ->assertSee('1 aggiornati');

    $this->assertDatabaseHas('teacher_profiles', ['id' => $selected->id, 'responsible_department_id' => $department->id]);
    $this->assertDatabaseHas('teacher_profiles', ['id' => $other->id, 'responsible_department_id' => null]);
});

it('does not expose table purging for department coordinator imports', function () {
    $admin = importAdmin();
    $department = Department::factory()->create(['internal_id' => 'A']);
    TeacherProfile::factory()->count(2)->create(['responsible_department_id' => $department->id]);

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->assertSee('1 dipartimento con coordinatore')
        ->assertDontSeeHtml('wire:click="confirmEmpty(\'department-coordinators\')"')
        ->call('confirmEmpty', 'department-coordinators')
        ->assertNotFound();

    $this->assertDatabaseHas('departments', ['internal_id' => 'A']);
});

it('imports one thousand valid records', function () {
    $admin = importAdmin();
    $rows = ['ID_cat_corso;descrizione'];
    for ($i = 1; $i <= 1000; $i++) {
        $rows[] = "C{$i};Categoria {$i}";
    }

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'categories')
        ->set('file', importCsv(implode("\n", $rows)))
        ->call('checkFile')
        ->assertSee('1000 validi')
        ->call('import')
        ->assertSee('1000 inseriti');

    $this->assertDatabaseCount('categories', 1000);
});

it('rejects files that exceed the record limit without saving data', function () {
    $admin = importAdmin();
    $rows = ['ID_cat_corso;descrizione'];
    for ($i = 1; $i <= 5001; $i++) {
        $rows[] = "C{$i};Categoria {$i}";
    }

    Livewire::actingAs($admin)->test('pages::imports.index')
        ->call('selectType', 'categories')
        ->set('file', importCsv(implode("\n", $rows)))
        ->call('checkFile')
        ->assertHasErrors('file');

    $this->assertDatabaseCount('categories', 0);
});
