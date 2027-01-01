@extends('staff.layout')
@section('title', $invitee ? 'Edit invitee' : 'Add invitee')
@section('content')
<p><a href="{{ route('staff.home') }}">Back to workspace</a></p>
<h1>{{ $invitee ? 'Edit invitee' : 'Add invitee' }}</h1>
<p class="muted">{{ $title }}</p>
<section>
    <form method="POST" action="{{ $invitee ? route('staff.invitees.update', [$eventId, $invitee->id]) : route('staff.invitees.store', $eventId) }}">
        @csrf
        <div class="grid">
            <div><label for="name">Full name</label><input id="name" name="name" value="{{ old('name', $invitee?->name) }}" maxlength="255" required></div>
            <div><label for="phone">Phone number</label><input id="phone" name="phone" type="tel" value="{{ old('phone', $invitee?->phone) }}" maxlength="20" placeholder="0712345678" required></div>
            <div><label for="email">Email (optional)</label><input id="email" name="email" type="email" value="{{ old('email', $invitee?->email) }}" maxlength="255"></div>
            <div><label for="category">Category (optional)</label><input id="category" name="category" value="{{ old('category', $invitee?->category) }}" maxlength="255"></div>
            @unless($invitee)
            <div><label for="card_type_id">Card type</label><select id="card_type_id" name="card_type_id" required><option value="">Select card type</option>
                @foreach($cardTypes as $id => $name)<option value="{{ $id }}" @selected((string) old('card_type_id') === (string) $id)>{{ $name }}</option>@endforeach
            </select></div>
            @endunless
        </div>
        @if($invitee)<p class="muted">Editing contact information does not regenerate or resend an existing card.</p>@endif
        <p><button>{{ $invitee ? 'Save invitee' : 'Add invitee' }}</button></p>
    </form>
</section>
@endsection
