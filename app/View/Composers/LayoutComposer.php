<?php

namespace App\View\Composers;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Faq;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LayoutComposer
{
    public function compose(View $view): void
    {
        $enrichmentStats = Activity::query()
            ->where('activity_type', ActivityType::ENRICHMENT->value)
            ->toBase()
            ->selectRaw('count(*) as activities_count, coalesce(sum(duration), 0) as enrichment_hours')
            ->first();

        $teacherIds = DB::table('activities')
            ->select('user_id')
            ->whereNotNull('user_id')
            ->union(DB::table('activities')->select('secondary_user_id')->whereNotNull('secondary_user_id'));

        $view->with([
            'activitiesCount' => (int) $enrichmentStats->activities_count,
            'teachersCount' => DB::query()->fromSub($teacherIds, 'activity_teachers')->count(),
            'enrichmentHours' => (int) $enrichmentStats->enrichment_hours,
            'faqs' => Faq::query()->orderBy('id')->get(),
            'isMaintenanceMode' => class_exists(SettingsService::class)
                && SettingsService::isMaintenanceMode()
                && auth()->check()
                && auth()->user()->isAdmin(),
            'isImpersonating' => auth()->check()
                && auth()->user()->isAdmin()
                && auth()->user()->isImpersonating(),
        ]);
    }
}
