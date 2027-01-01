@extends('staff.layout')
@section('title', 'Record client payment')
@section('content')
<p><a href="{{ route('staff.home') }}">Back to workspace</a></p>
<h1>Record client payment</h1>
<p class="muted">{{ $title }}</p>
<section>
    <form method="POST" action="{{ route('staff.billing.record', $eventId) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
        <div class="grid">
            <div><label for="amount">Amount (TZS)</label><input id="amount" name="amount" type="number" min="1" max="1000000000000" step="1" value="{{ old('amount') }}" required></div>
            <div><label for="method">Payment method</label><select name="method" id="method" required>
                <option value="">Select method</option>
                @foreach(['cash'=>'Cash','mobile_money'=>'Mobile money','bank'=>'Bank transfer','other'=>'Other'] as $key => $label)
                    <option value="{{ $key }}" @selected(old('method') === $key)>{{ $label }}</option>
                @endforeach
            </select></div>
            <div><label for="payment_date">Payment date</label><input id="payment_date" name="payment_date" type="date" value="{{ old('payment_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
            <div><label for="reference">Reference (optional)</label><input id="reference" name="reference" value="{{ old('reference') }}" maxlength="150"></div>
        </div>
        <p><button>Record payment</button></p>
    </form>
</section>
@endsection
