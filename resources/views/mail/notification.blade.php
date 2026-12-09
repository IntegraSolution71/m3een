@extends('mail.academy-layout')

@section('content')
    <h2 style="margin: 0 0 12px; font-size: 18px;">{{ $heading }}</h2>
    <p style="white-space: pre-line;">{{ $text }}</p>
    @if ($actionUrl)
        <p style="margin-top: 20px;">
            <a href="{{ $actionUrl }}" style="display: inline-block; padding: 10px 18px; border-radius: 6px; background: {{ $primaryColor }}; color: #ffffff; text-decoration: none;">{{ __('Open') }}</a>
        </p>
    @endif
@endsection
