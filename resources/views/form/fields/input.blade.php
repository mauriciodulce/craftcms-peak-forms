<div class="peak-form-field" data-peak-field="{{ $field->handle }}">
    <label for="{{ $field->id }}">@include('craftcms-peak-forms::form.label')</label>
    @include('craftcms-peak-forms::form.instructions')
    <input type="{{ $type }}" {{ $field->attributes() }} @if (filled($field->value)) value="{{ $field->value }}" @endif>
    @include('craftcms-peak-forms::form.errors')
</div>
