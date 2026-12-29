{{ $submissionId ? 'New submission' : 'This is a test' }}
@if (filled($text))

{!! $text !!}
@endif

Form: {!! $formName !!}
Date: {{ $date }}

{{ $submissionId ? "Read submission #{$submissionId} in the control panel" : 'Go to the submissions in the control panel' }}:
{!! $url !!}

You have to sign in. This email does not include the answers.
