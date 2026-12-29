<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $formName }}: new submission</title>
    </head>
    <body style="font-family: sans-serif; font-size: 16px; line-height: 1.5;">
        <h1 style="font-size: 20px;">{{ $submissionId ? 'New submission' : 'This is a test' }}</h1>
        @if (filled($text))
            <p>{!! nl2br(e($text)) !!}</p>
        @endif
        <p>
            Form: {{ $formName }}<br>
            Date: {{ $date }}
        </p>
        <p><a href="{{ $url }}">{{ $submissionId ? "Read submission #{$submissionId} in the control panel" : 'Go to the submissions in the control panel' }}</a></p>
        <p>You have to sign in. This email does not include the answers.</p>
    </body>
</html>
