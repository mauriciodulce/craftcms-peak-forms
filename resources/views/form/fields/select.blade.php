<div class="peak-form-field" data-peak-field="{{ $field->handle }}">
    <label for="{{ $field->id }}">@include('craftcms-peak-forms::form.label')</label>
    @include('craftcms-peak-forms::form.instructions')
    <select {{ $field->attributes() }}>
        <option value="">{{ __('Choose an option') }}</option>
        @foreach ($field->options() as $option)
            <option value="{{ $option->value }}" @selected($option->value === $field->value)>{{ $option->value }}</option>
        @endforeach
    </select>
    @include('craftcms-peak-forms::form.errors')
</div>
