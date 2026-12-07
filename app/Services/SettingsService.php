<?php

namespace App\Services;

use App\Models\Setting;

class SettingsService
{
    public const MAINTENANCE_MODE_KEY = 'maintenance_mode';

    public const LIKES_PUBLISHED = 'likes_published';

    public const RECOMMENDATIONS_PUBLISHED = 'recommendations_published';

    public const TEACHER_SCHEDULE_PUBLISHED = 'teacher_schedule_published';

    public const STUDENT_SCHEDULE_PUBLISHED = 'student_schedule_published';

    public const COURSE_SELECTION_PUBLISHED = 'course_selection_published';

    public function get(string $key, mixed $default = null): mixed
    {
        return Setting::query()->where('key', $key)->first()->value ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );
    }

    public function isMaintenanceModeEnabled(): bool
    {
        return $this->get(self::MAINTENANCE_MODE_KEY, false) === true;
    }

    public function isPublished(string $key): bool
    {
        return $this->get($key, false) === true;
    }
}
