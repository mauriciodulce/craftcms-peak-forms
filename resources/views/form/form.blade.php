<peak-form {{ $attributes->class('peak-form') }} data-sending="{{ __('Sending…') }}" data-failed="{{ __('Your message was not sent. Check your connection and try again; your answers are still here.') }}">
    <form id="{{ $id }}" method="post" action="{{ $action }}" class="peak-form-rows">
        @includeWhen($message, 'craftcms-peak-forms::form.summary')
        <template data-peak-summary-template>
            @include('craftcms-peak-forms::form.summary', ['message' => '', 'fieldErrors' => ['' => '']])
        </template>
        @foreach ($rows as $row)
            <div class="peak-form-row">
                @foreach ($row as $field)
                    @include($field->view())
                @endforeach
            </div>
        @endforeach
        @include('craftcms-peak-forms::form.honeypot')
        @includeWhen($turnstileKey, 'craftcms-peak-forms::form.turnstile')
        <button type="submit" class="peak-form-button">{{ $form->button }}</button>
    </form>
    <template data-peak-success-template>
        @include('craftcms-peak-forms::form.success')
    </template>
</peak-form>
@include('craftcms-peak-forms::form.assets')
