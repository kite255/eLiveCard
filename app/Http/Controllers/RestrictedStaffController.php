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
        if (! Auth::attempt($credentials + ['role' => [ScopedFeaturePermissionService::ROLE, \App\Services\DelegatedUserAdministration::ROLE, \App\Services\DelegatedUserAdministration::ADMIN_ROLE], 'is_active' => true])) {
            return back()->withErrors(['email' => 'Unable to sign in with these credentials.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route($request->user()->role === \App\Services\DelegatedUserAdministration::ROLE ? 'staff.admin.index' : 'staff.home');
    }

    public function logout(Request $request)
    {
        abort_unless(in_array($request->user()?->role, [ScopedFeaturePermissionService::ROLE, \App\Services\DelegatedUserAdministration::ROLE, \App\Services\DelegatedUserAdministration::ADMIN_ROLE], true), 403);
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

    public function editEvent(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'events.edit');
        $event = DB::table('events')->where('id', $id)->first(['title', 'venue_name', 'venue_address']);
        abort_unless($event, 404);

        return view('staff.edit-event', ['event' => $event, 'eventId' => $id]);
    }

    public function updateEvent(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'events.edit');
        app(\App\Services\RestrictedEventOperations::class)->updateEvent($this->staff($request), $id, $request->only(['title', 'venue_name', 'venue_address']));

        return redirect()->route('staff.home')->with('status', 'Event details updated.');
    }

    public function createInvitee(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'invitees.create');
        $title = DB::table('events')->where('id', $id)->value('title');
        abort_unless($title !== null, 404);
        $cardTypes = DB::table('card_types')->where('event_id', $id)->where('is_active', true)->orderBy('name')->pluck('name', 'id');

        return view('staff.invitee-form', ['title' => $title, 'eventId' => $id, 'cardTypes' => $cardTypes, 'invitee' => null]);
    }

    public function storeInvitee(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'invitees.create');
        app(\App\Services\RestrictedEventOperations::class)->createInvitee($this->staff($request), $id,
            $request->only(['name', 'phone', 'email', 'category', 'card_type_id']));

        return redirect()->route('staff.home')->with('status', 'Invitee added.');
    }

    public function editInvitees(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'invitees.edit');
        $title = DB::table('events')->where('id', $id)->value('title');
        abort_unless($title !== null, 404);
        $rows = DB::table('invitees')->where('event_id', $id)->orderBy('id')->paginate(25, ['id', 'name']);

        return view('staff.edit-invitees', ['title' => $title, 'eventId' => $id, 'rows' => $rows]);
    }

    public function editInvitee(Request $request, int $id, int $inviteeId)
    {
        $this->authorizeFeature($request, 'event', $id, 'invitees.edit');
        $title = DB::table('events')->where('id', $id)->value('title');
        $invitee = DB::table('invitees')->where('event_id', $id)->where('id', $inviteeId)->first(['id', 'name', 'phone', 'email', 'category']);
        abort_unless($title !== null && $invitee, 404);

        return view('staff.invitee-form', ['title' => $title, 'eventId' => $id, 'invitee' => $invitee, 'cardTypes' => []]);
    }

    public function updateInvitee(Request $request, int $id, int $inviteeId)
    {
        $this->authorizeFeature($request, 'event', $id, 'invitees.edit');
        app(\App\Services\RestrictedEventOperations::class)->updateInvitee($this->staff($request), $id, $inviteeId,
            $request->only(['name', 'phone', 'email', 'category']));

        return redirect()->route('staff.invitees.edit-list', $id)->with('status', 'Invitee updated.');
    }

    public function rsvp(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'rsvp.view');
        $title = DB::table('events')->where('id', $id)->value('title');
        abort_unless($title !== null, 404);
        $rows = DB::table('invitees')->where('event_id', $id)->orderBy('id')->paginate(25, ['name', 'rsvp_status']);

        return view('staff.rsvp', ['title' => $title, 'rows' => $rows]);
    }

    public function report(Request $request, int $id)
    {
        $this->authorizeFeature($request, 'event', $id, 'reports.view');
        $title = DB::table('events')->where('id', $id)->value('title');
        abort_unless($title !== null, 404);
        $query = DB::table('invitees')->where('event_id', $id);

        return view('staff.details', ['title' => $title.' — Event report', 'details' => [
            'Invitee records' => (clone $query)->count(),
            'Attending responses' => (clone $query)->where('rsvp_status', 'attending')->count(),
            'Not attending responses' => (clone $query)->where('rsvp_status', 'not_attending')->count(),
            'Checked-in invitee records' => (clone $query)->where('checked_in_count', '>', 0)->count(),
        ]]);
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

    public function billing(Request $request, int $id)
    {
        $order = $this->billingOrder($request, $id, 'billing.view');

        return view('staff.details', [
            'title' => $order->event->title,
            'details' => [
                'Cards ordered' => number_format($order->quantity),
                'Order amount (TZS)' => number_format($order->agreed_amount),
                'Received (TZS)' => number_format($order->received()),
                'Outstanding balance (TZS)' => number_format($order->balance()),
                'Payment status' => $order->paymentStatus(),
            ],
        ]);
    }

    public function billingQuantity(Request $request, int $id)
    {
        $order = $this->billingOrder($request, $id, 'billing.quantity.view');

        return view('staff.details', ['title' => $order->event->title, 'details' => [
            'Cards ordered' => number_format($order->quantity),
        ]]);
    }

    public function billingPricing(Request $request, int $id)
    {
        $order = $this->billingOrder($request, $id, 'billing.pricing.view');

        return view('staff.details', ['title' => $order->event->title, 'details' => [
            'Pricing method' => $order->pricing_mode === 'per_card' ? 'Per card' : 'Package',
            'Unit price (TZS)' => $order->pricing_mode === 'per_card' ? number_format($order->unit_price) : 'Not applicable',
            'Package price (TZS)' => $order->pricing_mode === 'per_card' ? 'Not applicable' : number_format($order->package_price),
            'Discount (TZS)' => number_format($order->discount),
        ]]);
    }

    public function payment(Request $request, int $id)
    {
        $order = $this->billingOrder($request, $id, 'billing.payments.record');

        return view('staff.billing-payment', [
            'title' => $order->event->title, 'eventId' => $id,
            'requestKey' => (string) \Illuminate\Support\Str::uuid(),
        ]);
    }

    public function recordPayment(Request $request, int $id)
    {
        $order = $this->billingOrder($request, $id, 'billing.payments.record');
        app(\App\Services\EventCardBilling::class)->recordPayment($this->staff($request), $order,
            $request->only(['amount', 'method', 'payment_date', 'reference', 'request_key']));

        return redirect()->route('staff.home')->with('status', 'Client payment recorded.');
    }

    public function paymentHistory(Request $request, int $id)
    {
        $order = $this->billingOrder($request, $id, 'billing.payments.history');
        $rows = $order->payments()->orderByDesc('payment_date')->orderByDesc('id')
            ->paginate(25, ['payment_date', 'method', 'reference', 'amount']);

        return view('staff.billing-history', ['title' => $order->event->title, 'rows' => $rows]);
    }

    private function billingOrder(Request $request, int $eventId, string $permission): \App\Models\EventCardOrder
    {
        $this->authorizeFeature($request, 'event', $eventId, $permission);

        return \App\Models\EventCardOrder::query()->where('event_id', $eventId)
            ->with('event:id,title')->withSum('payments', 'amount')->firstOrFail();
    }

    private function staff(Request $request): \App\Models\User
    {
        $user = $request->user();
        abort_unless(config('restricted_staff.enabled') && $user?->is_active && in_array($user->role, [ScopedFeaturePermissionService::ROLE, \App\Services\DelegatedUserAdministration::ADMIN_ROLE], true), 403);

        return $user;
    }

    private function authorizeFeature(Request $request, string $scope, int $id, string $permission): void
    {
        abort_unless(app(ScopedFeaturePermissionService::class)->allows($this->staff($request), $scope, $id, $permission), 404);
    }
}
