<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SettingsService;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SocialAuthController extends Controller
{
    public function __construct(private SettingsService $settings) {}

    /**
     * Redirect the user to the Google authentication page.
     */
    public function redirectToGoogle(): Response
    {
        if ($this->settings->isMaintenanceModeEnabled()
            && auth()->user()
            && ! auth()->user()->isAdmin()) {
            return response()->view('pages.maintenance', status: Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Obtain the user information from Google.
     */
    public function handleGoogleCallback(): Response
    {
        try {
            $googleProvider = Socialite::driver('google');

            if ($googleProvider instanceof AbstractProvider) {
                $googleUser = $googleProvider
                    ->stateless()
                    ->setHttpClient(
                        new Client([
                            'verify' => app()->environment('production'), // Disable SSL verification in local/staging
                        ])
                    )
                    ->user();
            } else {
                $googleUser = $googleProvider->user();
            }
        } catch (Throwable $e) {
            Log::error('Google OAuth driver error', [
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);

            return redirect('/login')->with('error', 'Errore durante il login con Google.');
        }

        // Find the user by email (only allow pre-registered users)
        $user = User::where('email', $googleUser->getEmail())->first();

        if (! $user) {
            Log::warning('Unauthorized Google login attempt', [
                'email' => $googleUser->getEmail(),
                'google_id' => $googleUser->getId(),
            ]);

            return redirect('/login')->with('error', 'Email non autorizzata per il login con Google.');
        }

        if ($this->settings->isMaintenanceModeEnabled() && ! $user->isAdmin()) {
            return response()->view('pages.maintenance', status: Response::HTTP_SERVICE_UNAVAILABLE);
        }

        // Link Google account if not already linked
        if (! $user->google_id) {
            $user->update(['google_id' => $googleUser->getId()]);
        }

        Auth::login($user);

        return redirect()->intended('/dashboard');
    }
}
