@extends('staff.layout')
@section('title', 'RSVP responses')
@section('content')
<p><a href="{{ route('staff.home') }}">Back to workspace</a></p>
<h1>RSVP responses</h1><p class="muted">{{ $title }}</p>
<section class="scroll"><table><thead><tr><th>Invitee</th><th>RSVP status</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row->name }}</td><td>{{ str($row->rsvp_status ?? 'pending')->headline() }}</td></tr>@empty<tr><td colspan="2">No responses</td></tr>@endforelse
</tbody></table>
@if($rows->hasPages())<p class="links">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Previous</a>@endif Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }} @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next</a>@endif</p>@endif
</section>
@endsection
