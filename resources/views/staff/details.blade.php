@extends('staff.layout')
@section('title', $title)
@section('content')
<p><a href="{{ route('staff.home') }}">Back to workspace</a></p>
<h1>{{ $title }}</h1>
<section>
    @foreach($details as $label => $value)
        <p><strong>{{ $label }}</strong> &nbsp; {{ $value ?? '—' }}</p>
    @endforeach
</section>
@endsection
