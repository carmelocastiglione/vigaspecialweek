<?php

namespace App\Providers;

use App\Models\Activity;
use App\Models\SupportRequest;
use App\Services\SettingsService;
use App\View\Composers\LayoutComposer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Permission\Middleware\RoleMiddleware;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerViewComposers();
        Livewire::addPersistentMiddleware([
            RoleMiddleware::class,
        ]);

        // Spatie può autorizzare prima di questo controllo se esiste un permesso con lo stesso nome dell'abilità.
        Gate::before(function ($user, $ability, array $arguments) {
            if (in_array($ability, ['assignments.view', 'assignments.create', 'assignments.delete'], true)) {
                return null;
            }

            // Il primo argomento è il modello interessato o la sua classe.
            $subject = $arguments[0] ?? null;

            if (($subject === Activity::class || $subject instanceof Activity)
                && in_array($ability, ['browseStudentActivities', 'viewStudentActivity', 'likeActivityAsStudent'], true)) {
                // Per queste azioni essere admin non basta: null lascia decidere ai controlli successivi e alla policy.
                return null;
            }

            // Per le altre azioni autorizza gli admin; null lascia decidere ai controlli successivi e alle policy.
            return $user->hasRole('admin') ? true : null;
        });
    }

    /**
     * Register view composers.
     */
    protected function registerViewComposers(): void
    {
        View::composer('home', LayoutComposer::class);
        View::composer('*::app.sidebar', function ($view): void {
            $settings = app(SettingsService::class);
            $view->with([
                'likesPublished' => $settings->isPublished(SettingsService::LIKES_PUBLISHED),
                'recommendationsPublished' => $settings->isPublished(SettingsService::RECOMMENDATIONS_PUBLISHED),
                'teacherSchedulePublished' => $settings->isPublished(SettingsService::TEACHER_SCHEDULE_PUBLISHED),
                'studentSchedulePublished' => $settings->isPublished(SettingsService::STUDENT_SCHEDULE_PUBLISHED),
                'courseSelectionPublished' => $settings->isPublished(SettingsService::COURSE_SELECTION_PUBLISHED),
                'openSupportRequestsCount' => auth()->user()?->hasRole('admin')
                    ? SupportRequest::query()->whereIn('status', ['new', 'in_progress'])->count()
                    : 0,
            ]);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            // Proibisce comandi distruttivi in produzione
            // Temporaneamente disabilitato
            // app()->isProduction(),
            false
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
