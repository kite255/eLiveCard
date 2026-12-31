@extends('staff.layout')
@section('title', 'Client payment history')
@section('content')
<p><a href="{{ route('staff.home') }}">Back to workspace</a></p>
<h1>Client payment history</h1>
<p class="muted">{{ $title }}</p>
<section class="scroll">
    <table><thead><tr><th>Date</th><th>Method</th><th>Reference</th><th>Amount (TZS)</th></tr></thead>
    <tbody>
    @forelse($rows as $row)
        <tr><td>{{ $row->payment_date->toDateString() }}</td><td>{{ str($row->method)->headline() }}</td><td>{{ $row->reference ?? '—' }}</td><td>{{ number_format($row->amount) }}</td></tr>
    @empty<tr><td colspan="4">No payments recorded.</td></tr>@endforelse
    </tbody></table>
    @if($rows->hasPages())
        <p class="links">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Previous</a>@endif Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }} @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next</a>@endif</p>
    @endif
</section>
@endsection
