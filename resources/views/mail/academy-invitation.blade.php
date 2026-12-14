@extends('mail.academy-layout')

@section('content')
    <p>{{ __(':inviter invited you to join :name as :role.', ['inviter' => $inviterName, 'name' => $academyName, 'role' => $roleName]) }}</p>
    <p><a href="{{ $acceptUrl }}" style="color: {{ $primaryColor }}">{{ __('Accept the invitation') }}</a></p>
    <p>{{ __('The link works for 7 days. If you do not have an M3een account yet, create one with this e-mail address first.') }}</p>
@endsection
