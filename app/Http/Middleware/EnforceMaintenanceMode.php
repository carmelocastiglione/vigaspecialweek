<?php

namespace App\Http\Middleware;

use App\Services\ImpersonationManager;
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

    public function __construct(private SettingsService $settings, private ImpersonationManager $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $impersonating = $request->session()->has(ImpersonationManager::SESSION_KEY);

        if ($impersonating && ! $this->impersonation->originalAdmin($request)) {
            $this->impersonation->clearSession($request);

            return redirect()->route('login')->with('error', 'La sessione di impersonificazione non è più valida. Effettua nuovamente l’accesso.');
        }

        if ($impersonating && $request->routeIs('logout') && $request->isMethod('POST')) {
            $this->impersonation->clearSession($request);

            return redirect()->route('home');
        }

        $maintenanceModeEnabled = $this->settings->isMaintenanceModeEnabled();
        $isAdmin = $request->user()?->isAdmin() === true;

        View::share('isMaintenanceMode', $maintenanceModeEnabled && ($isAdmin || $impersonating));

        if (! $maintenanceModeEnabled
            || $isAdmin
            || $impersonating
            || in_array($request->route()?->getName(), self::AUTHENTICATION_ROUTES, true)) {
            return $next($request);
        }

        return response()->view('pages.maintenance', status: Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
