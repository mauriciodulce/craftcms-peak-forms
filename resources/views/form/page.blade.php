{{-- Only for browsers without JavaScript: the answer to a submission. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $message ? __('Error: :form', ['form' => $form->name]) : $form->name }}</title>
    </head>
    <body>
        <main>
            <h1>{{ $form->name }}</h1>
            @if ($sent)
                @include('craftcms-peak-forms::form.success', ['form' => $form->definition(), 'id' => "form-{$form->handle}"])
            @else
                <x-craftcms-peak-forms::form :$form :$answers :$fieldErrors :$message />
            @endif
            <p><a href="{{ $back }}">{{ __('Go back to the site') }}</a></p>
        </main>
    </body>
</html>
