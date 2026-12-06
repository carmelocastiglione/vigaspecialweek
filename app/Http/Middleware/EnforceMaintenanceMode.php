<?php

namespace App\Http\Middleware;

use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class EnforceMaintenanceMode
{
    private const AUTHENTICATION_ROUTES = [
        'auth.email',
        'auth.google.callback',
        'auth.google.redirect',
        'login',
        'login.store',
        'logout',
    ];

    public function __construct(private SettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $maintenanceModeEnabled = $this->settings->isMaintenanceModeEnabled();
        $isAdmin = $request->user()?->isAdmin() === true;

        View::share('isMaintenanceMode', $maintenanceModeEnabled && $isAdmin);

        if (! $maintenanceModeEnabled
            || $isAdmin
            || in_array($request->route()?->getName(), self::AUTHENTICATION_ROUTES, true)) {
            return $next($request);
        }

        return response()->view('pages.maintenance', status: Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
