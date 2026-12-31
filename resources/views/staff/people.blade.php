@extends('staff.layout')
@section('title', $heading)
@section('content')
<p><a href="{{ route('staff.home') }}">Back to workspace</a></p>
<h1>{{ $heading }}</h1>
<p class="muted">{{ $title }}</p>
<section class="scroll">
    <table><thead><tr><th>Name</th><th>Phone</th></tr></thead>
        <tbody>@forelse($rows as $row)<tr><td>{{ $row->name }}</td><td>{{ $row->phone }}</td></tr>@empty<tr><td colspan="2">No records</td></tr>@endforelse</tbody>
    </table>
    @if($rows->hasPages())
        <p class="links">
            @if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Previous</a>@endif
            Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}
            @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next</a>@endif
        </p>
    @endif
</section>
@endsection
