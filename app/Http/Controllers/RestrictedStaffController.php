<?php

namespace App\Http\Controllers;

use App\Services\ScopedFeaturePermissionService;
use App\Support\RestrictedStaffWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class RestrictedStaffController extends Controller
{
    public function login(Request $request)
    {
        abort_unless(config('restricted_staff.enabled'), 404);
        abort_if($request->user(), 403);

        return view('staff.login');
    }

    public function authenticate(Request $request)
    {
        abort_unless(config('restricted_staff.enabled'), 404);
        abort_if($request->user(), 403);
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt($credentials + ['role' => ScopedFeaturePermissionService::ROLE, 'is_active' => true])) {
            return back()->withErrors(['email' => 'Unable to sign in with these credentials.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('staff.home');
    }

    public function logout(Request $request)
    {
        abort_unless($request->user()?->role === ScopedFeaturePermissionService::ROLE, 403);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staff.login');
    }

    public function home(Request $request)
    {
        $user = $this->staff($request);

        return view('staff.home', ['resources' => RestrictedStaffWorkspace::resources($user)]);
    }

    public function event(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'events.view');
        $event = DB::table('events')->where('id', $id)->first(['title', 'event_date', 'venue_name', 'status']);
        abort_unless($event, 404);

        return view('staff.details', ['title' => $event->title, 'details' => ['Date' => $event->event_date, 'Venue' => $event->venue_name, 'Status' => $event->status]]);
    }

    public function invitees(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'invitees.view');
        $title = DB::table('events')->where('id', $id)->value('title');
        abort_unless($title !== null, 404);
        $rows = DB::table('invitees')->where('event_id', $id)->orderBy('id')->paginate(25, ['name', 'phone']);

        return view('staff.people', ['title' => $title, 'heading' => 'Invitees', 'rows' => $rows]);
    }

    public function campaign(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'campaign', $id, 'campaigns.view');
        $campaign = DB::table('contribution_campaigns')->where('id', $id)->first(['name', 'deadline', 'status']);
        abort_unless($campaign, 404);

        return view('staff.details', ['title' => $campaign->name, 'details' => ['Deadline' => $campaign->deadline, 'Status' => $campaign->status]]);
    }

    public function contributors(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'campaign', $id, 'contributors.view');
        $title = DB::table('contribution_campaigns')->where('id', $id)->value('name');
        abort_unless($title !== null, 404);
        $rows = DB::table('contribution_recipients')->where('contribution_campaign_id', $id)->orderBy('id')->paginate(25, ['name', 'phone']);

        return view('staff.people', ['title' => $title, 'heading' => 'Contributors', 'rows' => $rows]);
    }

    private function staff(Request $request): \App\Models\User
    {
        $user = $request->user();
        abort_unless(config('restricted_staff.enabled') && $user?->is_active && $user->role === ScopedFeaturePermissionService::ROLE, 403);

        return $user;
    }

    private function authorizeFeature(Request $request, string $scope, int $id, string $permission): void
    {
        abort_unless(app(ScopedFeaturePermissionService::class)->allows($this->staff($request), $scope, $id, $permission), 404);
    }
}
