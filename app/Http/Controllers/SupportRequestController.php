<?php

namespace App\Http\Controllers;

use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportRequestController extends Controller
{
    public function create(): View
    {
        return view('support-requests.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact_email' => ['required', 'email', 'max:255'],
            'category' => ['required', Rule::in(array_keys(SupportRequest::CATEGORIES))],
            'description' => ['required', 'string', 'max:5000'],
        ]);

        $supportRequest = SupportRequest::create([
            ...$data,
            'user_id' => $request->user()?->id,
        ]);

        return redirect()->route('support-requests.create')->with('support_request_reference', $supportRequest->id);
    }

    public function index(): View
    {
        return view('support-requests.index', [
            'supportRequests' => SupportRequest::query()->with('assignee')->latest()->orderByDesc('id')->paginate(20),
        ]);
    }

    public function show(SupportRequest $supportRequest): View
    {
        return view('support-requests.show', [
            'supportRequest' => $supportRequest->load('user'),
            'admins' => User::role('admin')->orderBy('name')->orderBy('surname')->get(),
        ]);
    }

    public function update(Request $request, SupportRequest $supportRequest): RedirectResponse
    {
        $adminIds = User::role('admin')->pluck('id')->all();
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(SupportRequest::STATUSES))],
            'assigned_to' => ['nullable', 'integer', Rule::in($adminIds)],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $supportRequest->update($data);

        return redirect()->route('admin.support-requests.show', $supportRequest)->with('status', 'Richiesta aggiornata.');
    }
}
