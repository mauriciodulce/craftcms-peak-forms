import { h } from './dom.js';
import { canMove, nameOf, positionOf } from './layout.js';

const ARROWS = { up: '↑', down: '↓', left: '←', right: '→' };

export function palette(editor) {
   return h(
      'section',
      { class: 'panel', 'aria-label': 'Add a field' },
      h('h2', {}, 'Add a field'),
      ...editor.types.map(({ value, label }) =>
         h(
            'button',
            { type: 'button', class: 'add', 'data-focus': `add:${value}`, onclick: () => editor.add(value, label) },
            label,
         ),
      ),
   );
}

export function canvas(editor) {
   const { layout } = editor.state;

   if (layout.length === 0) {
      return h('p', { class: 'empty' }, editor.readOnly ? 'This form has no fields.' : 'Add the first field.');
   }

   return h(
      'ol',
      { class: 'rows' },
      ...layout.map((uids, index) =>
         h(
            'li',
            { 'aria-label': `Row ${index + 1}` },
            dropZone(editor, index),
            h('ul', { class: 'row' }, ...uids.map((uid) => card(editor, uid))),
         ),
      ),
      h('li', { role: 'presentation' }, dropZone(editor, layout.length)),
   );
}

function card(editor, uid) {
   const field = editor.state.fields[uid];

   return h(
      'li',
      {
         class: 'card',
         draggable: editor.readOnly ? null : 'true',
         'data-uid': uid,
         'data-selected': editor.selected === uid,
         'data-invalid': editor.hasErrors(uid),
         ondragstart: (event) => editor.drag.start(event, uid),
         ondragend: () => editor.drag.end(),
         ondragover: (event) => editor.drag.overCard(event, uid),
         ondragleave: (event) => editor.drag.leave(event),
         ondrop: (event) => editor.drag.dropOnCard(event, uid),
      },
      h(
         'button',
         {
            type: 'button',
            class: 'select',
            'data-focus': `select:${uid}`,
            'aria-pressed': String(editor.selected === uid),
            onclick: () => editor.select(uid),
            onkeydown: (event) => editor.onCardKey(event, uid),
         },
         h('strong', {}, field.name.trim() || 'Untitled'),
         h('small', {}, `${editor.typeOf(uid)?.label ?? field.type}${field.required ? ', required' : ''}`),
         editor.hasErrors(uid) ? warning() : null,
      ),
      editor.readOnly ? null : actions(editor, uid),
   );
}

const warning = () => h('small', { class: 'error' }, 'Needs attention');

/** Leaves every button in place, because this happens between a mouse press and its click. */
export function markCard(editor, uid) {
   const invalid = editor.hasErrors(uid);
   const button = editor.canvas.querySelector(`[data-focus="select:${uid}"]`);

   editor.canvas.querySelector(`[data-uid="${uid}"]`).toggleAttribute('data-invalid', invalid);
   button.querySelector('small[class="error"]')?.remove();

   if (invalid) {
      button.append(warning());
   }
}

function actions(editor, uid) {
   return h(
      'div',
      { class: 'actions' },
      ...Object.keys(ARROWS).map((direction) => moveButton(editor, uid, direction)),
      h(
         'button',
         {
            type: 'button',
            'aria-label': `Remove ${nameOf(editor.state, uid)}`,
            title: 'Remove',
            onclick: () => editor.remove(uid),
         },
         '×',
      ),
   );
}

function moveButton(editor, uid, direction) {
   const { row } = positionOf(editor.state, uid);
   const joins = editor.state.layout[row].length === 1 && ['left', 'right'].includes(direction);
   const label = joins ? `Join the row ${direction === 'left' ? 'above' : 'below'}` : `Move ${direction}`;

   return h(
      'button',
      {
         type: 'button',
         'data-focus': `${direction}:${uid}`,
         'aria-label': `${label}: ${nameOf(editor.state, uid)}`,
         title: label,
         disabled: !canMove(editor.state, uid, direction),
         onclick: () => editor.move(uid, direction),
      },
      ARROWS[direction],
   );
}

function dropZone(editor, index) {
   return h('div', {
      class: 'gap',
      ondragover: (event) => editor.drag.overGap(event),
      ondragleave: (event) => editor.drag.leave(event),
      ondrop: (event) => editor.drag.dropOnGap(event, index),
   });
}
