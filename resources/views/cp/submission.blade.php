@php($answers = array_filter($submission->labelledAnswers(), fn (array $answer): bool => filled($answer['value'])))

<dl>
    @foreach ($answers as $answer)
        <dt><strong>{{ $answer['label'] }}</strong></dt>
        <dd>{{ $answer['value'] }}</dd>
    @endforeach
    @if (filled($submission->ipText()))
        <dt><strong>IP address</strong></dt>
        <dd>{{ $submission->ipText() }}</dd>
    @endif
</dl>

@if (filled($logUrl))
    <p><a href="{{ $logUrl }}">See who has opened it</a></p>
@endif
