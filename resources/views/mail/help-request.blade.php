@extends('mail.academy-layout')

@section('content')
    @if ($kind === 'reply')
        <p>{{ __(':name replied to your message “:subject”:', ['name' => $academyName, 'subject' => $topic]) }}</p>
    @else
        <p>{{ __('Thank you for writing to :name. We will reply as soon as we can. Your reference is :reference.', ['name' => $academyName, 'reference' => $reference]) }}</p>
    @endif
    <blockquote style="margin: 16px 0; padding: 12px 16px; border-inline-start: 3px solid {{ $primaryColor }}; background: #f7f8fb; white-space: pre-line;">{{ $messageText }}</blockquote>
    <p><a href="{{ $link }}" style="color: {{ $primaryColor }}">{{ __('Open the conversation') }}</a></p>
    <p>{{ __('Keep this link private: anyone who has it can read and reply to this conversation.') }}</p>
@endsection
