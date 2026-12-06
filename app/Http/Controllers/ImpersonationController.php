<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ImpersonationManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    public function store(Request $request, User $user, ImpersonationManager $impersonation): RedirectResponse
    {
        $impersonation->start($request, $user);

        return redirect()->route('dashboard');
    }

    public function destroy(Request $request, ImpersonationManager $impersonation): RedirectResponse
    {
        $impersonation->stop($request);

        return redirect()->route('users.index');
    }
}
