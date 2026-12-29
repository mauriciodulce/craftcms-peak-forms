import assert from 'node:assert/strict';
import { test } from 'node:test';
import { mount } from './fake-dom.js';

await import('../../resources/js/peak-form-editor.js');

const TYPES = JSON.stringify([
   { value: 'text', label: 'Text', hasOptions: false, autofills: true },
   { value: 'email', label: 'Email', hasOptions: false, autofills: true },
   { value: 'select', label: 'Dropdown', hasOptions: true, autofills: false },
]);
const AUTOFILLS = JSON.stringify([{ value: 'name', label: 'Full name' }]);

const form = () => ({
   fields: {
      a: { type: 'text', handle: 'fullName', name: 'Full name', required: true },
      b: { type: 'email', handle: 'email', name: 'Email', required: false },
   },
   layout: [['a'], ['b']],
});

const editor = (input = form(), attributes = {}) =>
   mount(
      'peak-form-editor',
      { 'data-types': TYPES, 'data-autofills': AUTOFILLS, 'data-saved': '["a","b"]', ...attributes },
      input,
   );
const type = (input, value) => {
   input.value = value;
   input.fire('input');
   input.fire('change');
};
const button = (root, text) => root.all().find((item) => item.tag === 'button' && item.textContent === text);
const labelled = (root, label) => root.querySelector(`button[aria-label="${label}"]`);

test('adds a field, names it and saves it', () => {
   const { root, saved } = editor({ fields: {}, layout: [] });

   button(root, 'Text').fire('click');
   const label = root.querySelector('[data-focus="name"]');
   assert.equal(root.activeElement, label);

   label.value = 'Birth city';
   label.fire('input');

   const { fields, layout } = saved();
   const [uid] = Object.keys(fields);
   assert.match(uid, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
   assert.deepEqual(fields[uid], { type: 'text', handle: 'birthCity', name: 'Birth city', required: false });
   assert.deepEqual(layout, [[uid]]);
});

test('keeps the handle of a saved field when its label changes', () => {
   const { root, saved } = editor();

   root.querySelector('[data-focus="select:a"]').fire('click');
   const label = root.querySelector('[data-focus="name"]');
   label.value = 'Your name';
   label.fire('input');

   assert.equal(saved().fields.a.name, 'Your name');
   assert.equal(saved().fields.a.handle, 'fullName');
});

test('reorders with the buttons and the keyboard and keeps the focus', () => {
   const { root, saved } = editor();

   labelled(root, 'Move down: Full name').focus();
   labelled(root, 'Move down: Full name').fire('click');
   assert.deepEqual(saved().layout, [['b'], ['a']]);
   assert.equal(root.activeElement.dataset.focus, 'select:a');
   assert.equal(root.querySelector('p[role="status"]').textContent, 'Full name: row 2 of 2, position 1 of 1.');

   root.querySelector('[data-focus="select:a"]').fire('keydown', { key: 'ArrowLeft', altKey: true });
   assert.deepEqual(saved().layout, [['b', 'a']]);
});

test('reorders by dragging', () => {
   const { root, saved } = editor();
   const card = (uid) => root.querySelector(`li[data-uid="${uid}"]`);
   globalThis.requestAnimationFrame = (callback) => callback();
   card('a').getBoundingClientRect = () => ({ left: 0, width: 100 });

   card('b').fire('dragstart', { dataTransfer: { setData() {} } });
   card('a').fire('drop', { clientX: 10 });

   assert.deepEqual(saved().layout, [['b', 'a']]);
});

test('removes a field and selects the next one', () => {
   const { root, saved } = editor();

   root.querySelector('[data-focus="select:a"]').fire('click');
   labelled(root, 'Remove Full name').fire('click');

   assert.deepEqual(saved().layout, [['b']]);
   assert.deepEqual(Object.keys(saved().fields), ['b']);
   assert.equal(root.activeElement.dataset.focus, 'select:b');
});

test('only shows the form when it is read-only', () => {
   const { root, saved } = editor(form(), { readonly: '' });

   assert.equal(button(root, 'Text'), undefined);
   assert.equal(labelled(root, 'Remove Full name'), null);

   root.querySelector('[data-focus="select:a"]').fire('click');
   root.querySelector('[data-focus="select:a"]').fire('keydown', { key: 'ArrowDown', altKey: true });
   assert.equal(root.querySelector('[data-focus="name"]').disabled, true);
   assert.deepEqual(saved(), form());
});

test('puts the focus on “Add a field” after removing the last field', () => {
   const { root } = editor({ fields: { a: form().fields.a }, layout: [['a']] });

   labelled(root, 'Remove Full name').focus();
   labelled(root, 'Remove Full name').fire('click');

   assert.equal(root.activeElement.textContent, 'Text');
});

test('keeps the handle in step with the label of a new field after a save is rejected', () => {
   const rejected = { fields: { c: { type: 'text', handle: 'field', name: '', required: false } }, layout: [['c']] };
   const { root, saved } = editor(rejected);

   root.querySelector('[data-focus="select:c"]').fire('click');
   type(root.querySelector('[data-focus="name"]'), 'Phone number');

   assert.equal(saved().fields.c.handle, 'phoneNumber');
});

test('leaves the handle of a new field alone when someone had changed it', () => {
   const rejected = {
      fields: { c: { type: 'text', handle: 'phone', name: 'Phone number', required: false } },
      layout: [['c']],
   };
   const { root, saved } = editor(rejected);

   root.querySelector('[data-focus="select:c"]').fire('click');
   type(root.querySelector('[data-focus="name"]'), 'Your phone');

   assert.equal(saved().fields.c.handle, 'phone');
});

test('names untitled fields by their place', () => {
   const input = form();
   input.fields.b.name = '';
   const { root } = editor(input);

   assert.ok(labelled(root, 'Remove Untitled, row 2, position 1'));
   labelled(root, 'Move up: Untitled, row 2, position 1').fire('click');
   assert.equal(root.querySelector('p[role="status"]').textContent, 'Untitled: row 1 of 2, position 1 of 1.');
});

test('warns about a cleared label and ties the warning to its input', () => {
   const { root } = editor();
   root.querySelector('[data-focus="select:a"]').fire('click');
   const label = root.querySelector('[data-focus="name"]');
   assert.equal(label.getAttribute('aria-invalid'), null);

   type(label, '');
   const error = root.querySelector('p[class="error"]');
   assert.equal(error.textContent, 'Enter a label.');
   assert.equal(label.getAttribute('aria-invalid'), 'true');
   assert.ok(label.getAttribute('aria-describedby').split(' ').includes(error.getAttribute('id')));

   type(label, 'Your name');
   assert.equal(root.querySelector('p[class="error"]'), null);
   assert.equal(label.getAttribute('aria-invalid'), null);
});

test('opens on the first field the server rejected and marks it', () => {
   const input = form();
   input.fields.b.name = '';
   const { root } = editor(input, { 'data-errors': '{"b":{"name":"The field in row 2, position 1 needs a label."}}' });

   assert.equal(root.querySelector('p[class="error"]').textContent, 'The field in row 2, position 1 needs a label.');
   assert.equal(root.querySelector('[data-focus="name"]').getAttribute('aria-invalid'), 'true');
   assert.match(root.querySelector('[data-focus="select:b"]').textContent, /Needs attention/);
   assert.doesNotMatch(root.querySelector('[data-focus="select:a"]').textContent, /Needs attention/);
});

test('edits instructions, options and autofill', () => {
   const { root, saved } = editor();
   root.querySelector('[data-focus="select:a"]').fire('click');

   type(root.querySelector('[data-focus="instructions"]'), 'As on your card.');
   type(root.querySelector('[data-focus="autocomplete"]'), 'name');
   assert.equal(root.querySelector('[data-focus="options"]'), null);

   type(root.querySelector('[data-focus="type"]'), 'select');
   assert.equal(root.querySelector('[data-focus="autocomplete"]'), null);
   type(root.querySelector('[data-focus="options"]'), 'North\n\n South ');

   const { a } = saved().fields;
   assert.equal(a.instructions, 'As on your card.');
   assert.equal(a.autocomplete, 'name');
   assert.equal(a.type, 'select');
   assert.deepEqual(a.options, ['North', 'South']);
});

test('forgets the errors of the settings that a new type hides', () => {
   const input = form();
   input.fields.a = { ...input.fields.a, type: 'select', options: [] };
   const { root } = editor(input, { 'data-errors': '{"a":{"options":"Enter at least one option."}}' });
   assert.match(root.querySelector('[data-focus="select:a"]').textContent, /Needs attention/);

   type(root.querySelector('[data-focus="type"]'), 'text');
   assert.doesNotMatch(root.querySelector('[data-focus="select:a"]').textContent, /Needs attention/);
});

test('keeps the card under the pointer when a warning changes, so the click is not lost', () => {
   const { root } = editor();
   root.querySelector('[data-focus="select:a"]').fire('click');
   const label = root.querySelector('[data-focus="name"]');
   label.value = '';
   label.fire('input');
   const pressed = [root.querySelector('[data-focus="select:b"]'), root.querySelector('[data-focus="down:a"]')];
   label.fire('change');

   assert.deepEqual(
      [root.querySelector('[data-focus="select:b"]'), root.querySelector('[data-focus="down:a"]')].map(
         (item, index) => item === pressed[index],
      ),
      [true, true],
   );
   assert.match(root.querySelector('[data-focus="select:a"]').textContent, /Needs attention/);
   assert.equal(root.querySelector('li[data-uid="a"]').hasAttribute('data-invalid'), true);
});

test('says what a field fills in by itself', () => {
   const types = JSON.stringify(
      JSON.parse(TYPES).map((item) => (item.value === 'email' ? { ...item, autofill: 'Email' } : item)),
   );
   const { root } = editor(form(), { 'data-types': types });

   root.querySelector('[data-focus="select:b"]').fire('click');
   assert.equal(root.querySelector('[data-focus="autocomplete"]').children[0].textContent, 'Automatic (Email)');
});
