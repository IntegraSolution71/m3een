@extends('mail.academy-layout')

@section('content')
    <p>{{ __('This is a test email from :name.', ['name' => $academyName]) }}</p>
    <p>{{ __('Your students will see emails like this one, with your academy name as the sender and replies going to your address.') }}</p>
@endsection
