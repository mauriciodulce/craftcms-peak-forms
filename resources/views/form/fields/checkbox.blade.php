<div class="peak-form-field" data-peak-field="{{ $field->handle }}">
    <div class="peak-form-option">
        <input type="checkbox" value="1" {{ $field->attributes() }} @checked($field->value)>
        <label for="{{ $field->id }}">@include('craftcms-peak-forms::form.label')</label>
    </div>
    @include('craftcms-peak-forms::form.instructions')
    @include('craftcms-peak-forms::form.errors')
</div>
