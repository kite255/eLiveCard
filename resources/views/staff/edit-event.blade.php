@extends('staff.layout')
@section('title', 'Edit event details')
@section('content')
<p><a href="{{ route('staff.home') }}">Back to workspace</a></p>
<h1>Edit event details</h1>
<section>
    <form method="POST" action="{{ route('staff.event.update', $eventId) }}">
        @csrf
        <label for="title">Event name</label><input id="title" name="title" value="{{ old('title', $event->title) }}" maxlength="255" required>
        <label for="venue_name">Venue name</label><input id="venue_name" name="venue_name" value="{{ old('venue_name', $event->venue_name) }}" maxlength="255">
        <label for="venue_address">Venue address</label><input id="venue_address" name="venue_address" value="{{ old('venue_address', $event->venue_address) }}" maxlength="2000">
        <p class="muted">Existing personalized cards are not automatically regenerated or resent after editing.</p>
        <p><button>Save event details</button></p>
    </form>
</section>
@endsection
