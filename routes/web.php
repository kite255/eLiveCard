<?php

use App\Exports\InviteeSampleExport;
use App\Http\Controllers\CardTemplateDesignerController;
use App\Http\Controllers\ContributionPledgeController;
use App\Http\Controllers\GateCheckInController;
use App\Http\Controllers\GateVerifyController;
use App\Http\Controllers\InviteeLocationController;
use App\Http\Controllers\InviteeMediaController;
use App\Http\Controllers\InviteePageController;
use App\Http\Controllers\InviteeCalendarController;
use App\Http\Controllers\PublicCardController;
use App\Http\Controllers\PublicEventController;
use App\Http\Controllers\PublicRsvpReportController;
use App\Http\Controllers\RsvpController;
use App\Http\Controllers\RsvpShareController;
use App\Models\CardTemplate;
use App\Models\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/*
|--------------------------------------------------------------------------
| Public Website
|--------------------------------------------------------------------------
|
| Public marketing and information pages for eLive Card.
|
*/
Route::view('/', 'welcome')
    ->name('home');

Route::get('/events', [PublicEventController::class, 'index'])
    ->name('events.index');

Route::get('/events/{event}', [PublicEventController::class, 'show'])
    ->whereNumber('event')
    ->name('events.show');

Route::prefix('g/{event:gate_share_token}')
    ->where(['event' => '(?:[A-Za-z0-9_-]{22}|[a-f0-9]{24})'])
    ->name('gate.share.')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->group(function (): void {
        Route::get('/', [GateCheckInController::class, 'show'])->name('show');
        Route::get('/attendees', [GateCheckInController::class, 'attendees'])->name('attendees');
        Route::get('/statistics', [GateCheckInController::class, 'statistics'])->name('statistics');
        Route::get('/scans', [GateCheckInController::class, 'scans'])->name('scans');
        Route::post('/verify', [GateCheckInController::class, 'verify'])->name('verify');
        Route::post('/confirm', [GateCheckInController::class, 'confirm'])->name('confirm');
        Route::post('/correct', [GateCheckInController::class, 'correct'])->name('correct');
    });

Route::prefix('go/{event:gate_officer_token}')
    ->where(['event' => '(?:[A-Za-z0-9_-]{22}|[a-f0-9]{64})'])
    ->name('gate.share.officer.')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->group(function (): void {
        Route::get('/', [GateCheckInController::class, 'show'])->name('show');
        Route::get('/attendees', [GateCheckInController::class, 'attendees'])->name('attendees');
        Route::get('/statistics', [GateCheckInController::class, 'statistics'])->name('statistics');
        Route::get('/scans', [GateCheckInController::class, 'scans'])->name('scans');
        Route::post('/verify', [GateCheckInController::class, 'verify'])->name('verify');
        Route::post('/confirm', [GateCheckInController::class, 'confirm'])->name('confirm');
        Route::post('/correct', [GateCheckInController::class, 'correct'])->name('correct');
    });

Route::get('/p/{token}', [ContributionPledgeController::class, 'show'])
    ->where('token', \App\Services\ContributionPledgeService::TOKEN_PATTERN)
    ->middleware(['throttle:60,1', 'cache.headers:no_store'])
    ->name('contribution.pledge.show');

Route::post('/p/{token}', [ContributionPledgeController::class, 'store'])
    ->where('token', \App\Services\ContributionPledgeService::TOKEN_PATTERN)
    ->middleware(['throttle:15,1', 'cache.headers:no_store'])
    ->name('contribution.pledge.store');

Route::prefix('contribute/{token}')->where(['token' => '[a-f0-9]{48}'])
    ->name('contribution.public.')->middleware([\App\Http\Middleware\ThrottlePublicContribution::class, 'cache.headers:no_store'])
    ->group(function (): void {
        Route::get('/', [\App\Http\Controllers\ContributionPublicRegistrationController::class, 'show'])->name('show');
        Route::post('/start', [\App\Http\Controllers\ContributionPublicRegistrationController::class, 'start'])->block(60, 10)->name('start');
        Route::post('/verify-phone', [\App\Http\Controllers\ContributionPublicRegistrationController::class, 'verifyPhone'])->block(60, 10)->name('verify-phone');
        Route::post('/verify', [\App\Http\Controllers\ContributionPublicRegistrationController::class, 'verify'])->block(60, 10)->name('verify');
        Route::post('/restart', [\App\Http\Controllers\ContributionPublicRegistrationController::class, 'restart'])->block(60, 10)->name('restart');
    });

Route::get('/contribution-reports/{campaign}/public-link.svg', \App\Http\Controllers\ContributionPublicQrController::class)
    ->whereNumber('campaign')->middleware(['auth', 'throttle:15,1', 'cache.headers:no_store'])->name('contribution.public.qr');

// Authenticated, campaign-scoped finance export; no invitation-panel permission required.
Route::get('/contribution-reports/{campaign}/balances.csv', \App\Http\Controllers\ContributionReportExportController::class)
    ->whereNumber('campaign')
    ->middleware(['auth', 'throttle:15,1', 'cache.headers:no_store'])
    ->name('contribution.reports.csv');

Route::get('/contribution-reports/{campaign}/financial.xlsx', \App\Http\Controllers\ContributionFinancialExcelController::class)
    ->whereNumber('campaign')->middleware(['auth', 'throttle:5,1', 'cache.headers:no_store'])->name('contribution.reports.xlsx');

Route::get('/contribution-payments/{payment}/receipt', \App\Http\Controllers\ContributionPaymentReceiptController::class)
    ->whereNumber('payment')->middleware(['auth', 'throttle:30,1', 'cache.headers:no_store'])->name('contribution.payments.receipt');

Route::get('/contribution-reports/{campaign}/backup.xlsx', \App\Http\Controllers\ContributionCampaignBackupController::class)
    ->whereNumber('campaign')
    ->middleware(['auth', 'throttle:5,1', 'cache.headers:no_store'])
    ->name('contribution.reports.backup');

Route::view('/about', 'pages.about')
    ->name('about');

Route::view('/contact', 'pages.contact')
    ->name('contact');

Route::view('/privacy-policy', 'pages.privacy-policy')
    ->name('privacy-policy');

Route::view('/terms', 'pages.terms')
    ->name('terms');

/*
|--------------------------------------------------------------------------
| Public Invitee Digital Page
|--------------------------------------------------------------------------
|
| Main invitee-facing page opened from SMS or WhatsApp.
|
| Example:
| Local: http://127.0.0.1:8002/i/NPTUIN
| Live:  https://digital.elive.co.tz/i/NPTUIN
|
*/
Route::get('/i/{shortCode}', [InviteePageController::class, 'show'])
    ->where('shortCode', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.page');

Route::get('/i/{shortCode}/calendar', InviteeCalendarController::class)
    ->where('shortCode', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.calendar');

Route::post('/i/{shortCode}/rsvp', [RsvpController::class, 'submit'])
    ->where('shortCode', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.rsvp');

Route::post('/i/{shortCode}/wish', [InviteePageController::class, 'storeWish'])
    ->where('shortCode', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.wish');

Route::put(
    '/i/{shortCode}/wishes/{wish}',
    [InviteePageController::class, 'updateWish']
)
    ->where('shortCode', '[A-Za-z0-9]+')
    ->whereNumber('wish')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.wish.update');

Route::get('/i/{shortCode}/media/{photo}', [InviteeMediaController::class, 'guest'])
    ->where('shortCode', '[A-Za-z0-9]+')
    ->whereNumber('photo')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.media');

Route::get('/admin/invitee-media/{photo}', [InviteeMediaController::class, 'organizer'])
    ->whereNumber('photo')
    ->middleware(['auth', \App\Http\Middleware\RestrictContributionOnly::class, 'throttle:120,1', 'cache.headers:no_store'])
    ->name('admin.invitee-media');

Route::post('/i/{shortCode}/photo', [InviteePageController::class, 'storePhoto'])
    ->where('shortCode', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.photo');

Route::put(
    '/i/{shortCode}/photos/{photo}',
    [InviteePageController::class, 'updatePhoto']
)
    ->where('shortCode', '[A-Za-z0-9]+')
    ->whereNumber('photo')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.photo.update');

Route::delete(
    '/i/{shortCode}/photos/{photo}',
    [InviteePageController::class, 'deletePhoto']
)
    ->where('shortCode', '[A-Za-z0-9]+')
    ->whereNumber('photo')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.photo.delete');

/*
|--------------------------------------------------------------------------
| Public Invitee Location Redirect
|--------------------------------------------------------------------------
|
| Used by the WhatsApp LOCATION button.
|
| Example:
| Local: http://127.0.0.1:8002/l/DI9YD5
| Live:  https://digital.elive.co.tz/l/DI9YD5
|
| The route redirects to the latest Google Maps link saved in the admin
| event dashboard. This allows you to update the location later without
| changing old WhatsApp messages.
|
*/
Route::get('/l/{shortCode}', InviteeLocationController::class)
    ->where('shortCode', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('invitee.location');

/*
|--------------------------------------------------------------------------
| Standalone RSVP Confirmation Page
|--------------------------------------------------------------------------
|
| Useful when invitee opens direct RSVP link.
|
*/
Route::get('/rsvp/{token}', [RsvpController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('rsvp.show');

Route::post('/rsvp/{token}', [RsvpController::class, 'submit'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('rsvp.submit');

Route::get('/rsvp/{token}/thank-you', [RsvpController::class, 'thankYou'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('rsvp.thank-you');


/*
|--------------------------------------------------------------------------
| Public Read-only RSVP Client Report
|--------------------------------------------------------------------------
|
| Secure client-facing RSVP progress page.
| The token is stored as a SHA-256 hash on the event record.
|
*/
Route::get(
    '/rsvp-report/{token}',
    [PublicRsvpReportController::class, 'show']
)
    ->where('token', '[A-Za-z0-9]{40,128}')
    ->middleware('throttle:120,1')
    ->name('public.rsvp-report');

Route::get(
    '/r/{share}',
    [PublicRsvpReportController::class, 'showShort']
)
    ->where('share', '[a-z0-9-]+-[A-Za-z0-9]{10}')
    ->middleware('throttle:120,1')
    ->name('public.rsvp-report.short');

/*
|--------------------------------------------------------------------------
| Public Generated Invitation Card
|--------------------------------------------------------------------------
|
| Example:
| View:     https://digital.elive.co.tz/card/ELV-2026-ZRKJ7A
| Download: https://digital.elive.co.tz/card/ELV-2026-ZRKJ7A/download
|
*/
Route::get('/card/{serialNumber}', [PublicCardController::class, 'show'])
    ->where('serialNumber', '[A-Za-z0-9\-]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('public.card.show');

Route::get('/card/{serialNumber}/download', [PublicCardController::class, 'download'])
    ->where('serialNumber', '[A-Za-z0-9\-]+')
    ->middleware(['throttle:120,1', 'cache.headers:no_store'])
    ->name('public.card.download');

/*
|--------------------------------------------------------------------------
| Card Template Preview
|--------------------------------------------------------------------------
|
| Serves uploaded template images through Laravel.
| Useful when direct /storage access returns 403 Forbidden.
|
*/
Route::get('/card-template-preview/{cardTemplate}', function (CardTemplate $cardTemplate) {
    abort_if(
        ! $cardTemplate->template_image,
        404,
        'Template image is missing.'
    );

    abort_if(
        ! Storage::disk('public')->exists($cardTemplate->template_image),
        404,
        'Template image file was not found.'
    );

    return response()->file(
        Storage::disk('public')->path($cardTemplate->template_image)
    );
})->name('card-template.preview');

/*
|--------------------------------------------------------------------------
| Public Gate Verification Page
|--------------------------------------------------------------------------
|
| Displays scanned invitee verification result.
| The QR token itself is secure. Actual check-in submit is protected by auth.
|
*/
Route::get('/gate/verify/{token}', [GateVerifyController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('gate.verify.show');

/*
|--------------------------------------------------------------------------
| Authenticated Admin/User Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', \App\Http\Middleware\RestrictContributionOnly::class])->group(function () {
    /*
    |--------------------------------------------------------------------------
    | Invitee Sample Excel Download
    |--------------------------------------------------------------------------
    */
    Route::get('/invitees/sample-excel', function () {
        return Excel::download(
            new InviteeSampleExport(),
            'elive-card-invitees-sample.xlsx'
        );
    })->name('invitees.sample-excel');

    /*
    |--------------------------------------------------------------------------
    | Drag-and-Drop Card Template Designer
    |--------------------------------------------------------------------------
    */
    Route::get(
        '/admin/card-templates/{cardTemplate}/designer',
        [CardTemplateDesignerController::class, 'show']
    )->name('card-templates.designer');

    Route::post(
        '/admin/card-templates/{cardTemplate}/designer/save',
        [CardTemplateDesignerController::class, 'save']
    )->name('card-templates.designer.save');

    Route::post(
        '/admin/card-templates/{cardTemplate}/designer/placeholders',
        [CardTemplateDesignerController::class, 'createPlaceholder']
    )->name('card-templates.designer.placeholders.create');

    Route::delete(
        '/admin/card-templates/{cardTemplate}/designer/placeholders/{placeholder}',
        [CardTemplateDesignerController::class, 'deletePlaceholder']
    )->name('card-templates.designer.placeholders.delete');

    /*
    |--------------------------------------------------------------------------
    | RSVP Client Sharing Controls
    |--------------------------------------------------------------------------
    |
    | These endpoints allow authorized event managers to:
    | - view the current secure client report link,
    | - generate or regenerate the link,
    | - disable the link.
    |
    */
    Route::get(
        '/admin/events/{event}/rsvp-share',
        [RsvpShareController::class, 'show']
    )
        ->whereNumber('event')
        ->name('admin.events.rsvp-share.show');

    Route::post(
        '/admin/events/{event}/rsvp-share',
        [RsvpShareController::class, 'generate']
    )
        ->whereNumber('event')
        ->middleware('throttle:30,1')
        ->name('admin.events.rsvp-share.generate');

    Route::delete(
        '/admin/events/{event}/rsvp-share',
        [RsvpShareController::class, 'disable']
    )
        ->whereNumber('event')
        ->middleware('throttle:30,1')
        ->name('admin.events.rsvp-share.disable');

    /*
    |--------------------------------------------------------------------------
    | Gate Scanner Entry Route
    |--------------------------------------------------------------------------
    |
    | Opens the selected event scanner when an event ID is supplied.
    | Without an event ID, redirects to the events page so the user can
    | choose the correct event before scanning.
    |
    */
    Route::get('/admin/gate-check-in', function () {
        $user = auth()->user();
        $eventId = request()->integer('event');

        if ($eventId <= 0) {
            return redirect('/admin/dashboard')
                ->with('warning', 'Select an event before opening the gate scanner.');
        }

        $event = Event::query()->find($eventId);

        if (! $event) {
            return redirect('/admin/dashboard')
                ->with('warning', 'The selected event could not be found.');
        }

        $canAccessEvent = $user
            && (
                (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                || (int) $event->user_id === (int) $user->id
                || (
                    method_exists($event, 'canBeCheckedInBy')
                    && $event->canBeCheckedInBy($user)
                )
                || (
                    method_exists($user, 'canAccessEvent')
                    && $user->canAccessEvent($event)
                )
            );

        abort_unless($canAccessEvent, 403);

        return redirect()->route('gate.check-in.show', [
            'event' => $event->getKey(),
        ]);
    })->name('gate.check-in.entry');

    /*
    |--------------------------------------------------------------------------
    | Professional Gate Check-in Page
    |--------------------------------------------------------------------------
    |
    | Scanner page:
    | GET /gate/events/{event}/check-in
    |
    | QR/manual verification:
    | POST /gate/events/{event}/verify
    |
    | Manual search alias:
    | POST /gate/events/{event}/manual-search
    |
    | Both verify and manual-search can accept:
    | scanned_value, search, serial number, phone, name, or short code,
    | depending on GateCheckInController::verify().
    |
    */
    Route::get('/gate/events/{event}/attendees', [GateCheckInController::class, 'attendees'])
        ->whereNumber('event')
        ->name('gate.check-in.attendees');

    Route::get('/gate/events/{event}/statistics', [GateCheckInController::class, 'statistics'])
        ->whereNumber('event')->middleware('throttle:120,1')
        ->name('gate.check-in.statistics');

    Route::get(
        '/gate/events/{event}/check-in',
        [GateCheckInController::class, 'show']
    )
        ->whereNumber('event')
        ->name('gate.check-in.show');

    // Human-readable share link; the event ID keeps the lookup unambiguous.
    // Existing numeric scanner links remain valid for older invitations.
    Route::get(
        '/gate/events/{event}/{slug}/check-in',
        [GateCheckInController::class, 'showNamed']
    )
        ->whereNumber('event')
        ->where('slug', '[a-z0-9-]+')
        ->name('gate.check-in.named');

    Route::post(
        '/gate/events/{event}/verify',
        [GateCheckInController::class, 'verify']
    )
        ->whereNumber('event')
        ->middleware('throttle:120,1')
        ->name('gate.check-in.verify');

    /*
    |--------------------------------------------------------------------------
    | Manual Search Route Alias
    |--------------------------------------------------------------------------
    |
    | This fixes manual search forms that submit to gate.manual-search.
    | It uses the same verify() method so you do not need a separate
    | manualSearch() method unless you want one later.
    |
    */
    Route::post(
        '/gate/events/{event}/manual-search',
        [GateCheckInController::class, 'verify']
    )
        ->whereNumber('event')
        ->middleware('throttle:120,1')
        ->name('gate.manual-search');

    Route::post(
        '/gate/events/{event}/confirm',
        [GateCheckInController::class, 'confirm']
    )
        ->whereNumber('event')
        ->middleware('throttle:120,1')
        ->name('gate.check-in.confirm');

    Route::post('/gate/events/{event}/correct', [GateCheckInController::class, 'correct'])
        ->whereNumber('event')->middleware('throttle:120,1')->name('gate.check-in.correct');

    /*
    |--------------------------------------------------------------------------
    | QR Token Check-in Submit
    |--------------------------------------------------------------------------
    */
    Route::post(
        '/gate/verify/{token}/check-in',
        [GateVerifyController::class, 'checkIn']
    )
        ->where('token', '[A-Za-z0-9]+')
        ->middleware('throttle:120,1')
        ->name('gate.verify.check-in');
});

/*
|--------------------------------------------------------------------------
| Restricted staff (isolated, opt-in workspace)
|--------------------------------------------------------------------------
*/
Route::prefix('staff')->name('staff.')->controller(\App\Http\Controllers\RestrictedStaffController::class)
    ->middleware('cache.headers:no_store')->group(function (): void {
        Route::get('/login', 'login')->name('login');
        Route::post('/login', 'authenticate')->middleware('throttle:5,1')->name('authenticate');
        Route::middleware('auth')->group(function (): void {
            Route::post('/logout', 'logout')->name('logout');
            Route::get('/', 'home')->name('home');
            Route::get('/events/{id}', 'event')->whereNumber('id')->name('event');
            Route::get('/events/{id}/invitees', 'invitees')->whereNumber('id')->name('invitees');
            Route::get('/events/{id}/edit', 'editEvent')->whereNumber('id')->name('event.edit');
            Route::post('/events/{id}/edit', 'updateEvent')->whereNumber('id')->name('event.update');
            Route::get('/events/{id}/invitees/create', 'createInvitee')->whereNumber('id')->name('invitees.create');
            Route::post('/events/{id}/invitees/create', 'storeInvitee')->whereNumber('id')->name('invitees.store');
            Route::get('/events/{id}/invitees/edit', 'editInvitees')->whereNumber('id')->name('invitees.edit-list');
            Route::get('/events/{id}/invitees/{inviteeId}/edit', 'editInvitee')->whereNumber(['id', 'inviteeId'])->name('invitees.edit');
            Route::post('/events/{id}/invitees/{inviteeId}/edit', 'updateInvitee')->whereNumber(['id', 'inviteeId'])->name('invitees.update');
            Route::get('/events/{id}/rsvp', 'rsvp')->whereNumber('id')->name('rsvp');
            Route::get('/events/{id}/report', 'report')->whereNumber('id')->name('report');
            Route::get('/events/{id}/billing', 'billing')->whereNumber('id')->name('billing');
            Route::get('/events/{id}/billing/quantity', 'billingQuantity')->whereNumber('id')->name('billing.quantity');
            Route::get('/events/{id}/billing/pricing', 'billingPricing')->whereNumber('id')->name('billing.pricing');
            Route::get('/events/{id}/billing/payment', 'payment')->whereNumber('id')->name('billing.payment');
            Route::post('/events/{id}/billing/payment', 'recordPayment')->whereNumber('id')->name('billing.record');
            Route::get('/events/{id}/billing/history', 'paymentHistory')->whereNumber('id')->name('billing.history');
            Route::get('/campaigns/{id}', 'campaign')->whereNumber('id')->name('campaign');
            Route::get('/campaigns/{id}/contributors', 'contributors')->whereNumber('id')->name('contributors');
        });
    });

Route::prefix('admin/restricted-staff')->name('staff.admin.')
    ->middleware(['auth', 'cache.headers:no_store'])
    ->controller(\App\Http\Controllers\RestrictedStaffAdminController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'create')->name('create');
        Route::get('/{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}/grant', 'grant')->whereNumber('id')->name('grant');
        Route::post('/{id}/revoke', 'revoke')->whereNumber('id')->name('revoke');
        Route::post('/{id}/status', 'status')->whereNumber('id')->name('status');
        Route::post('/{id}/profile', 'applyProfile')->whereNumber('id')->name('profile');
    });

Route::prefix('admin/user-administrators')->name('staff.delegation.')
    ->middleware(['auth', 'cache.headers:no_store'])
    ->controller(\App\Http\Controllers\UserAdministratorController::class)
    ->group(function (): void {
        Route::post('/{id}/management', 'management')->whereNumber('id')->name('management');
        Route::get('/', 'index')->name('index');
        Route::post('/', 'create')->name('create');
        Route::get('/{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}/grant', 'grant')->whereNumber('id')->name('grant');
        Route::post('/{id}/revoke', 'revoke')->whereNumber('id')->name('revoke');
        Route::post('/{id}/status', 'status')->whereNumber('id')->name('status');
    });
