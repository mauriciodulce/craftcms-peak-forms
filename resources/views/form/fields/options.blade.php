<fieldset class="peak-form-field" data-peak-field="{{ $field->handle }}" {{ $field->groupAttributes() }}>
    <legend>@include('craftcms-peak-forms::form.label')</legend>
    @include('craftcms-peak-forms::form.instructions')
    @foreach ($field->options() as $option)
        <div class="peak-form-option">
            <input type="{{ $type }}" value="{{ $option->value }}" {{ $option->attributes }}>
            <label for="{{ $option->id }}">{{ $option->value }}</label>
        </div>
    @endforeach
    @include('craftcms-peak-forms::form.errors')
</fieldset>
