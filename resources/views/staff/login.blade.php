@extends('staff.layout')
@section('title', 'Staff sign in')
@section('content')
<section style="max-width:440px;margin:40px auto">
    <h1>Staff sign in</h1>
    <form method="POST" action="{{ route('staff.authenticate') }}">
        @csrf
        <label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required>
        <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required>
        <p><button>Sign in</button></p>
    </form>
</section>
@endsection
