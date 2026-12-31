@extends('staff.layout')
@section('title', 'My workspace')
@section('content')
<h1>My workspace</h1>
@forelse($resources as $resource)
    <section>
        <div class="muted">{{ $resource['scope'] === 'event' ? 'Event' : 'Contribution campaign' }}</div>
        <h2>{{ $resource['title'] }}</h2>
        <div class="links">
            @foreach($resource['links'] as $link)
                <a class="button" href="{{ $link['url'] }}">{{ $link['label'] }}</a>
            @endforeach
        </div>
    </section>
@empty
    <section>No features have been assigned to your account.</section>
@endforelse
@endsection
