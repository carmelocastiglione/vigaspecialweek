<?php

use App\Enums\ActivityType;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\SupportRequestController;
use App\Models\Activity;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

// Login con email
Route::view('/login/email', 'pages.auth.login-email')->name('auth.email');

Route::get('/supporto', [SupportRequestController::class, 'create'])->name('support-requests.create');
Route::post('/supporto', [SupportRequestController::class, 'store'])->middleware('throttle:10,1')->name('support-requests.store');

// Login con Google
Route::get('/auth/google', [SocialAuthController::class, 'redirectToGoogle'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [SocialAuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

Route::post('/impersonation/stop', [ImpersonationController::class, 'destroy'])
    ->middleware('auth')
    ->name('admin.impersonate.stop');

Route::livewire('/activities', 'pages::student.activities')->name('public.activities');
Route::livewire('/activities/{activity}', 'pages::student.activity-details')->name('public.activities.show');

Route::middleware(['auth', 'verified', 'role:student'])->group(function () {
    Route::livewire('/student/course-selection', 'pages::student.course-selection')->name('student.course-selection');
    Route::livewire('/student/schedule', 'pages::student.schedule')->name('student.schedule');
    Route::livewire('/student/activities', 'pages::student.activities')->name('student.activities');
    Route::livewire('/student/activities/{activity}', 'pages::student.activity-details')->name('student.activities.show');
});

Route::middleware(['auth', 'verified', 'role:teacher'])->group(function () {
    Route::livewire('/teacher/schedule', 'pages::teacher.schedule')->name('teacher.schedule');
    Route::livewire('/teacher/classes', 'pages::teacher.classes')->name('teacher.classes');
    Route::livewire('/teacher/classes/{assignment}', 'pages::teacher.class-details')->whereNumber('assignment')->name('teacher.classes.show');
    Route::livewire('/teacher/activities', 'pages::teacher.activities')->name('teacher.activities');
});

Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/support-requests', [SupportRequestController::class, 'index'])->name('admin.support-requests.index');
    Route::get('/support-requests/{supportRequest}', [SupportRequestController::class, 'show'])->name('admin.support-requests.show');
    Route::patch('/support-requests/{supportRequest}', [SupportRequestController::class, 'update'])->name('admin.support-requests.update');
    Route::livewire('/activity-assignments', 'pages::admin.activity-assignments')->name('admin.activity-assignments');
    Route::livewire('/imports', 'pages::imports.index')->name('imports.index');
    Route::livewire('/exports', 'pages::exports.index')->name('exports.index');
    Route::get('/exports/{type}', [ExportController::class, 'download'])->name('exports.download');
    Route::livewire('/schedule', 'pages::schedule.index')->name('admin.schedule');
    // Impostazioni amministrative
    Route::livewire('/settings', 'pages::settings.admin.index')->name('settings.admin.index');
    Route::livewire('/settings/publication', 'pages::settings.admin.publication')->name('settings.admin.publication');
    Route::livewire('/settings/deadlines', 'pages::settings.admin.deadlines')->name('settings.admin.deadlines');
    Route::livewire('/settings/faqs', 'pages::settings.admin.faqs')->name('settings.admin.faqs');
    Route::livewire('/settings/slots', 'pages::settings.admin.slots')->name('settings.admin.slots');
    // Gestione Utenti
    Route::livewire('/users', 'pages::users.index')->name('users.index');
    Route::post('/users/{user}/impersonate', [ImpersonationController::class, 'store'])->name('admin.impersonate.start');
    Route::livewire('/users/create/{type?}', 'pages::users.create')->name('users.create');
    Route::livewire('/users/{user}/edit', 'pages::users.edit')->name('users.edit');
    Route::livewire('/assignments', 'pages::assignments.index')->name('assignments.index');
    // Gestione Dipartimenti
    Route::livewire('/departments', 'pages::departments.index')->name('departments.index');
    Route::livewire('/departments/create', 'pages::departments.create')->name('departments.create');
    Route::livewire('/departments/{department}/edit', 'pages::departments.edit')->name('departments.edit');
    // Gestione Categorie
    Route::livewire('/categories', 'pages::categories.index')->name('categories.index');
    Route::livewire('/categories/create', 'pages::categories.create')->name('categories.create');
    Route::livewire('/categories/{category}/edit', 'pages::categories.edit')->name('categories.edit');
    // Gestione Materie
    Route::livewire('/subjects', 'pages::subjects.index')->name('subjects.index');
    Route::livewire('/subjects/create', 'pages::subjects.create')->name('subjects.create');
    Route::livewire('/subjects/{subject}/edit', 'pages::subjects.edit')->name('subjects.edit');
    // Gestione Aule
    Route::livewire('/classrooms', 'pages::classrooms.index')->name('classrooms.index');
    Route::livewire('/classrooms/create', 'pages::classrooms.create')->name('classrooms.create');
    Route::livewire('/classrooms/{classroom}/edit', 'pages::classrooms.edit')->name('classrooms.edit');
    // Gestione Classi
    Route::livewire('/school-classes', 'pages::school-classes.index')->name('school-classes.index');
    Route::livewire('/school-classes/create', 'pages::school-classes.create')->name('school-classes.create');
    Route::livewire('/school-classes/{schoolClass}/manage', 'pages::school-classes.manage')->name('school-classes.manage');
    Route::livewire('/school-classes/{schoolClass}/edit', 'pages::school-classes.edit')->name('school-classes.edit');
    // Gestione AttivitÃ 
    foreach (['remedial-activities' => ActivityType::REMEDIAL, 'enrichment-activities' => ActivityType::ENRICHMENT] as $prefix => $type) {
        Route::livewire("/{$prefix}", 'pages::activities.index')->defaults('activityType', $type->value)->name("{$prefix}.index");
        Route::livewire("/{$prefix}/create", 'pages::activities.create')->defaults('activityType', $type->value)->name("{$prefix}.create");
        Route::livewire("/{$prefix}/{activity}/edit", 'pages::activities.edit')->defaults('activityType', $type->value)->name("{$prefix}.edit");
        Route::livewire("/{$prefix}/{activity}/repetitions", 'pages::activities.repetitions')->defaults('activityType', $type->value)->name("{$prefix}.repetitions");
        Route::livewire("/{$prefix}/{activity}/repetitions/{repetition}/students", 'pages::activities.repetition-students')->defaults('activityType', $type->value)->name("{$prefix}.repetitions.students");
        Route::livewire("/{$prefix}/{activity}/repetitions/{repetition}/schedule", 'pages::activities.repetition-schedule')->defaults('activityType', $type->value)->name("{$prefix}.repetitions.schedule");
    }

    Route::redirect('/activities', '/admin/enrichment-activities')->name('activities.index');
    Route::redirect('/activities/create', '/admin/enrichment-activities/create')->name('activities.create');
    Route::get('/activities/{activity}/edit', function (Activity $activity) {
        $prefix = $activity->activity_type === ActivityType::REMEDIAL ? 'remedial-activities' : 'enrichment-activities';

        return redirect()->route("{$prefix}.edit", $activity);
    })->name('activities.edit');
    Route::livewire('/likes', 'pages::likes.index')->name('admin.likes');
    Route::livewire('/recovery-recommendations', 'pages::recovery-recommendations.index')->name('admin.recovery-recommendations');
    Route::livewire('/recovery-recommendations/{assignment}', 'pages::recovery-recommendations.show')->whereNumber('assignment')->name('admin.recovery-recommendations.show');
});

// require __DIR__.'/settings.php';
