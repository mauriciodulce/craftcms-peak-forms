@use('CraftCms\Cms\Cp\FormFields')

@includeWhen($errors->any(), 'craftcms-peak-forms::cp.errors')

@if ($form->exists)
    <input type="hidden" name="uid" value="{{ $form->uid }}">
@endif

{!! FormFields::textFieldHtml([
    'label' => 'Name',
    'id' => 'name',
    'name' => 'name',
    'value' => old('name', $form->name),
    'errors' => $errors->get('name') ?: null,
    'required' => true,
    'disabled' => $readOnly,
]) !!}

{!! FormFields::textFieldHtml([
    'label' => 'Handle',
    'instructions' => 'How you will refer to this form in the templates.',
    'id' => 'handle',
    'name' => 'handle',
    'value' => old('handle', $form->handle),
    'errors' => $errors->get('handle') ?: null,
    'required' => true,
    'disabled' => $readOnly,
    'class' => 'code',
]) !!}

<peak-form-editor id="peak-form-editor" data-types="{{ json_encode($types) }}" data-autofills="{{ json_encode($autofills) }}" data-saved="{{ json_encode(array_keys($form->fields)) }}" data-errors="{{ json_encode((object) $fieldErrors) }}" @readonly($readOnly)>
    <input type="hidden" name="form" value="{{ $editor }}">
</peak-form-editor>

{!! FormFields::textFieldHtml([
    'label' => 'Button text',
    'id' => 'button',
    'name' => 'button',
    'value' => old('button', $settings['button']),
    'errors' => $errors->get('button') ?: null,
    'disabled' => $readOnly,
]) !!}

{!! FormFields::textareaFieldHtml([
    'label' => 'Success message',
    'instructions' => 'Shown in place of the form after it is sent.',
    'id' => 'successMessage',
    'name' => 'successMessage',
    'value' => old('successMessage', $settings['successMessage']),
    'errors' => $errors->get('successMessage') ?: null,
    'disabled' => $readOnly,
]) !!}

{!! FormFields::lightswitchFieldHtml([
    'label' => 'Cloudflare Turnstile',
    'instructions' => 'Checks that the visitor is a person.',
    'warning' => $hasTurnstileKeys ? null : 'Turnstile needs TURNSTILE_SITE_KEY and TURNSTILE_SECRET_KEY in the .env file. Without them, a form with this switch on cannot be sent.',
    'id' => 'turnstile',
    'name' => 'turnstile',
    'on' => (bool) old('turnstile', $settings['turnstile']),
    'disabled' => $readOnly,
]) !!}

<script type="module" src="{{ $script }}"></script>
