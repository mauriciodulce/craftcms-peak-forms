<div class="peak-form-field" data-peak-field="{{ $field->handle }}">
    <label for="{{ $field->id }}">@include('craftcms-peak-forms::form.label')</label>
    @include('craftcms-peak-forms::form.instructions')
    <textarea rows="5" {{ $field->attributes() }}>{{ $field->value }}</textarea>
    @include('craftcms-peak-forms::form.errors')
</div>
