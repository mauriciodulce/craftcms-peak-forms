import { h } from './dom.js';

export function settings(editor) {
   const uid = editor.selected;
   const field = editor.state.fields[uid];

   return h(
      'section',
      { class: 'panel', 'aria-label': 'Field settings' },
      h('h2', {}, 'Field settings'),
      ...(field ? controls(editor, uid, field) : [h('p', {}, 'Select a field.')]),
   );
}

function controls(editor, uid, field) {
   const { hasOptions, autofills, autofill } = editor.typeOf(uid) ?? {};
   const update = (key, read = (target) => target.value) => ({
      oninput: ({ target }) => editor.update(uid, { [key]: read(target) }),
   });

   const handle = text(editor, 'handle', field.handle, {
      class: 'code',
      spellcheck: 'false',
      oninput: ({ target }) => editor.rehandle(uid, target.value),
   });

   return [
      control(editor, uid, 'name', {
         label: 'Label',
         required: true,
         input: text(editor, 'name', field.name, {
            oninput: ({ target }) => (handle.value = editor.rename(uid, target.value)),
         }),
      }),
      control(editor, uid, 'handle', { label: 'Handle', required: true, input: handle }),
      control(editor, uid, 'type', {
         label: 'Type',
         input: select(editor, 'type', field.type, editor.types, {
            onchange: ({ target }) => editor.retype(uid, target.value),
         }),
      }),
      control(editor, uid, 'instructions', {
         label: 'Instructions',
         help: 'Shown under the label.',
         input: area(editor, 'instructions', field.instructions ?? '', update('instructions')),
      }),
      hasOptions
         ? control(editor, uid, 'options', {
              label: 'Options',
              help: 'One per line.',
              required: true,
              input: area(editor, 'options', (field.options ?? []).join('\n'), update('options', lines)),
           })
         : null,
      autofills
         ? control(editor, uid, 'autocomplete', {
              label: 'Autofill',
              help: 'What the field asks about the visitor, so that their browser can fill it in.',
              input: select(
                 editor,
                 'autocomplete',
                 field.autocomplete ?? '',
                 [
                    { value: '', label: autofill ? `Automatic (${autofill})` : 'Nothing about the visitor' },
                    ...editor.autofills,
                 ],
                 update('autocomplete'),
              ),
           })
         : null,
      h(
         'label',
         { class: 'check' },
         h('input', {
            type: 'checkbox',
            checked: field.required,
            disabled: editor.readOnly,
            'data-focus': 'required',
            onchange: ({ target }) => editor.update(uid, { required: target.checked }),
         }),
         'Required',
      ),
   ].filter(Boolean);
}

function control(editor, uid, attribute, { label, input, help = null, required = false }) {
   const helpId = `${attribute}-help`;
   const errorId = `${attribute}-error`;
   const wrapper = h(
      'div',
      { class: 'control' },
      h('label', { for: attribute }, required ? `${label} (required)` : label),
      help ? h('p', { id: helpId, class: 'help' }, help) : null,
      input,
   );
   let error = null;

   const show = (message) => {
      error?.remove();
      error = message ? h('p', { id: errorId, class: 'error' }, message) : null;

      if (error) {
         wrapper.append(error);
         input.setAttribute('aria-invalid', 'true');
      } else {
         input.removeAttribute('aria-invalid');
      }

      const descriptions = [help && helpId, error && errorId].filter(Boolean).join(' ');
      descriptions ? input.setAttribute('aria-describedby', descriptions) : input.removeAttribute('aria-describedby');
   };

   input.toggleAttribute('required', required);
   input.addEventListener('change', () => show(editor.recheck(uid, attribute)));
   show(editor.errors[uid]?.[attribute]);

   return wrapper;
}

function text(editor, name, value, attributes) {
   return h('input', { type: 'text', value, autocomplete: 'off', ...common(editor, name), ...attributes });
}

function area(editor, name, value, attributes) {
   return h('textarea', { rows: '3', ...common(editor, name), ...attributes }, value);
}

function select(editor, name, value, options, attributes) {
   return h(
      'select',
      { ...common(editor, name), ...attributes },
      ...options.map((option) => h('option', { value: option.value, selected: option.value === value }, option.label)),
   );
}

function common(editor, name) {
   return { id: name, 'data-focus': name, disabled: editor.readOnly };
}

function lines({ value }) {
   return value
      .split('\n')
      .map((line) => line.trim())
      .filter(Boolean);
}
