<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;

class PublicEventController extends Controller
{
    public function index(Request $request): View
    {
        $language = $request->query('lang') === 'sw' ? 'sw' : 'en';
        $status = $request->query('status');
        $status = in_array($status, ['active', 'upcoming', 'completed'], true) ? $status : 'all';
        $type = $request->query('type');
        $type = is_string($type) && array_key_exists($type, Event::eventTypes()) ? $type : '';
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';

        $query = Event::query()->publiclyVisible()
            ->when($type !== '', fn (Builder $q) => $q->where('event_type', $type))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $q) use ($search): void {
                    foreach (['title', 'invitation_title_en', 'invitation_title_sw', 'venue_name'] as $column) {
                        $q->orWhereLike($column, '%'.$search.'%', caseSensitive: false);
                    }
                });
            });

        $activeEvents = in_array($status, ['all', 'active'], true)
            ? (clone $query)->active()->orderBy('event_date')->orderBy('start_time')->orderBy('id')->paginate(9, ['*'], 'active_page')->withQueryString() : null;
        $upcomingEvents = in_array($status, ['all', 'upcoming'], true)
            ? (clone $query)->upcoming()->orderBy('event_date')->orderBy('start_time')->orderBy('id')->paginate(9, ['*'], 'upcoming_page')->withQueryString() : null;
        $completedEvents = in_array($status, ['all', 'completed'], true)
            ? (clone $query)->completed()->orderByDesc('event_date')->orderByDesc('start_time')->orderByDesc('id')->paginate(9, ['*'], 'completed_page')->withQueryString() : null;

        return view('pages.events', compact('activeEvents', 'upcomingEvents', 'completedEvents', 'language', 'status', 'type', 'search'));
    }

    public function show(Request $request, Event $event): View
    {
        abort_unless($event->canBeShownPublicly(), 404);

        $language = $request->query('lang') === 'sw' ? 'sw' : 'en';

        return view('pages.event-details', compact('event', 'language'));
    }
}
