<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Category;
use App\Models\Classroom;
use App\Models\Deadline;
use App\Models\Department;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        /** @var User $user */
        $user = auth()->user();

        // Mostra solo le scadenze di oggi o future, in ordine cronologico.
        $data = [
            'deadlines' => Deadline::query()->whereDate('date', '>=', today())
                ->orderBy('date')->orderBy('id')->limit(5)->get(),
        ];

        if ($user->hasRole('admin')) {
            // Evidenzia dati incompleti senza presumere che una tabella popolata sia completa.
            $data['missingTables'] = collect([
                'Categorie' => Category::query()->exists(),
                'Aule' => Classroom::query()->exists(),
                'Dipartimenti' => Department::query()->exists(),
                'Materie' => Subject::query()->exists(),
                'Classi' => SchoolClass::query()->exists(),
                'Profili docenti' => TeacherProfile::query()->exists(),
                'Profili studenti' => StudentProfile::query()->exists(),
                'Assegnazioni docente-classe-materia' => ! $user->can('assignments.view') || TeachingAssignment::query()->exists(),
                'Attività di potenziamento' => Activity::query()->where('activity_type', ActivityType::ENRICHMENT->value)->exists(),
                'Attività di rinforzo' => Activity::query()->where('activity_type', ActivityType::REMEDIAL->value)->exists(),
            ])->filter(fn (bool $exists) => ! $exists)->keys();

            $data['teachersWithoutProfiles'] = User::role('teacher')->doesntHave('teacherProfile')->count();
            $data['studentsWithoutProfiles'] = User::role('student')->doesntHave('studentProfile')->count();
            $data['studentsWithoutClass'] = StudentProfile::whereNull('school_class_id')->count();
            $data['classesWithoutStudents'] = SchoolClass::doesntHave('studentProfiles')->count();
            $data['classesWithoutCoordinator'] = SchoolClass::doesntHave('coordinators')->count();
            $data['departmentsWithoutCoordinator'] = Department::doesntHave('coordinators')->count();
            $data['activitiesWithoutLikes'] = Activity::doesntHave('likedByUsers')->count();
            $data['teachersWithoutAssignments'] = $user->can('assignments.view')
                ? User::role('teacher')->doesntHave('teacherProfile.teachingAssignments')->count()
                : null;

            // Riassume l'interesse complessivo e le attività con più like.
            $data['likesCount'] = DB::table('activity_likes')->count();
            $data['likesLastSevenDays'] = DB::table('activity_likes')
                ->where('created_at', '>=', today()->subDays(6))
                ->where('created_at', '<', today()->addDay())->count();
            $data['likesPreviousSevenDays'] = DB::table('activity_likes')
                ->where('created_at', '>=', today()->subDays(13))
                ->where('created_at', '<', today()->subDays(6))->count();
            $data['topActivities'] = Activity::query()->has('likedByUsers')->withCount('likedByUsers')
                ->orderByDesc('liked_by_users_count')->orderBy('title')->orderBy('id')->limit(5)->get();
            $data['recommendationsCount'] = DB::table('recovery_recommendations')->count();

            $lastFiveMinutes = now()->subMinutes(5);
            $startOfToday = today();
            $lastSevenDays = now()->subDays(7);

            $data['userActivityByRole'] = Role::query()->withCount([
                'users as active_last_five_minutes_count' => fn (Builder $query) => $query->where('last_login_at', '>=', $lastFiveMinutes),
                'users as active_today_count' => fn (Builder $query) => $query->where('last_login_at', '>=', $startOfToday),
                'users as active_last_seven_days_count' => fn (Builder $query) => $query->where('last_login_at', '>=', $lastSevenDays),
                'users as never_logged_in_count' => fn (Builder $query) => $query->whereNull('last_login_at'),
            ])->orderBy('name')->get();
        }

        if (! $user->hasRole('admin') && $user->hasRole('teacher')) {
            // Le assegnazioni e le segnalazioni sono limitate al docente autenticato.
            $assignments = TeachingAssignment::query()
                ->whereHas('teacherProfile', fn (Builder $query) => $query->where('user_id', $user->id));
            $data['assignmentCount'] = (clone $assignments)->count();
            $data['assignments'] = $assignments->with(['schoolClass', 'subject'])->withCount('recommendedStudents')
                ->orderBy('id')->limit(5)->get();
            $activities = Activity::query()->where('user_id', $user->id);
            $data['teacherActivityCount'] = (clone $activities)->count();
            $data['teacherActivities'] = $activities
                ->withCount('likedByUsers')->orderByDesc('liked_by_users_count')
                ->orderBy('title')->orderBy('id')->limit(5)->get();
        }

        if (! $user->hasRole('admin') && $user->hasRole('student')) {
            // Le preferenze sono visibili esclusivamente al rispettivo studente.
            $data['favoriteCount'] = $user->likedActivities()->count();
            $data['favoriteActivities'] = $user->likedActivities()->orderBy('title')->orderBy('activities.id')->limit(5)->get();
        }

        return view('dashboard', $data);
    }
}
