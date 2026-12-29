import { canvas, markCard, palette } from './canvas.js';
import { check } from './checks.js';
import { h, uuid } from './dom.js';
import { Drag } from './drag.js';
import {
   addField,
   describePosition,
   moveField,
   nameOf,
   positionOf,
   removeField,
   titleOf,
   toHandle,
   uniqueHandle,
   updateField,
} from './layout.js';
import { settings } from './settings.js';

const KEYS = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right' };

/** Edits the JSON of the hidden input inside it. */
class PeakFormEditor extends HTMLElement {
   selected = null;
   drag = new Drag(this);

   connectedCallback() {
      document.addEventListener('click', this.onSummaryLink);

      if (this.shadowRoot) {
         return;
      }

      this.input = this.querySelector('input[type="hidden"]');
      this.types = JSON.parse(this.dataset.types);
      this.autofills = JSON.parse(this.dataset.autofills);
      this.errors = JSON.parse(this.dataset.errors ?? '{}');
      this.readOnly = this.hasAttribute('readonly');

      const { fields, layout } = JSON.parse(this.input.value);
      this.state = { fields: { ...fields }, layout: layout ?? [] };
      this.newFields = this.findNewFields(new Set(JSON.parse(this.dataset.saved)));
      this.selected = this.state.layout.flat().find((uid) => this.hasErrors(uid)) ?? null;

      this.canvas = h('section', { class: 'canvas', 'aria-label': 'Form fields' });
      this.settings = h('div', { class: 'side' });
      this.status = h('p', { role: 'status', class: 'visually-hidden' });

      this.attachShadow({ mode: 'open' }).append(
         h('link', { rel: 'stylesheet', href: new URL('../css/peak-form-editor.css', import.meta.url).href }),
         h(
            'div',
            { class: 'editor' },
            ...(this.readOnly ? [] : [h('div', { class: 'side' }, palette(this))]),
            this.canvas,
            this.settings,
         ),
         this.status,
      );

      this.renderCanvas();
      this.renderSettings();
      document.getElementById('peak-form-errors')?.focus();
   }

   disconnectedCallback() {
      document.removeEventListener('click', this.onSummaryLink);
   }

   /** The error summary is outside the editor, so a plain link cannot reach the inputs in here. */
   onSummaryLink = (event) => {
      const link = event.target.closest?.('a[data-peak-field]');

      if (link) {
         event.preventDefault();
         this.select(link.dataset.peakField);
         this.focusOn(link.dataset.peakAttribute);
      }
   };

   /** After a rejected save, a new field keeps following its label unless someone wrote its handle. */
   findNewFields(saved) {
      return new Set(
         Object.entries(this.state.fields)
            .filter(
               ([uid, { name, handle }]) => !saved.has(uid) && uniqueHandle(this.state, toHandle(name), uid) === handle,
            )
            .map(([uid]) => uid),
      );
   }

   typeOf(uid) {
      return this.types.find(({ value }) => value === this.state.fields[uid].type);
   }

   hasErrors(uid) {
      return Object.keys(this.errors[uid] ?? {}).length > 0;
   }

   /** Returns the message to show beside the input, if any. */
   recheck(uid, attribute) {
      const message = check(this.state, uid, attribute, this.types);
      const { [attribute]: previous, ...others } = this.errors[uid] ?? {};
      this.errors[uid] = message ? { ...others, [attribute]: message } : others;

      if (message !== (previous ?? null)) {
         markCard(this, uid);
         this.say(message ?? '');
      }

      return message;
   }

   renderCanvas() {
      const focused = this.shadowRoot.activeElement?.dataset.focus;
      this.canvas.replaceChildren(canvas(this));

      if (focused?.includes(':')) {
         this.focusOn(focused);
      }
   }

   renderSettings() {
      this.settings.replaceChildren(settings(this));
   }

   focusOn(key) {
      const element = this.shadowRoot.querySelector(`[data-focus="${key}"]`);

      // A button that has just been disabled cannot keep the focus.
      if (element?.disabled && key.includes(':')) {
         this.focusOn(`select:${key.split(':')[1]}`);
      } else {
         element?.focus();
      }
   }

   apply(state, uid = null) {
      const moved = uid !== null && state !== this.state;
      this.commit(state);

      if (moved) {
         this.say(`${titleOf(state, uid)}: ${describePosition(state, uid)}.`);
      }
   }

   commit(state) {
      this.state = state;
      this.input.value = JSON.stringify(state);
      this.input.dispatchEvent(new Event('change', { bubbles: true }));
      this.renderCanvas();
   }

   select(uid) {
      this.selected = uid;
      this.renderCanvas();
      this.renderSettings();
   }

   add(type, label) {
      const uid = uuid();
      this.newFields.add(uid);
      this.commit(addField(this.state, uid, type, label));
      this.select(uid);
      this.say(`${label} added.`);
      this.shadowRoot.querySelector('[data-focus="name"]').select();
   }

   remove(uid) {
      const name = nameOf(this.state, uid);
      const { row } = positionOf(this.state, uid);
      this.commit(removeField(this.state, uid));

      const next = this.state.layout[Math.min(row, this.state.layout.length - 1)]?.[0] ?? null;
      this.select(this.selected === uid ? next : this.selected);
      this.focusOn(next ? `select:${next}` : `add:${this.types[0].value}`);
      this.say(`${name} removed.`);
   }

   move(uid, direction) {
      this.apply(moveField(this.state, uid, direction), uid);
   }

   update(uid, changes) {
      this.commit(updateField(this.state, uid, changes));
   }

   /** The handle follows the label until the field is saved or the handle is edited. */
   rename(uid, name) {
      const { handle } = this.state.fields[uid];
      const next = this.newFields.has(uid) ? uniqueHandle(this.state, toHandle(name), uid) : handle;
      this.update(uid, { name, handle: next });

      return next;
   }

   rehandle(uid, handle) {
      this.newFields.delete(uid);
      this.update(uid, { handle });
   }

   retype(uid, type) {
      // Their inputs go away or start again with the new type.
      ['type', 'options', 'autocomplete'].forEach((attribute) => delete this.errors[uid]?.[attribute]);
      this.update(uid, { type });
      this.renderSettings();
      this.focusOn('type');
   }

   onCardKey(event, uid) {
      const direction = KEYS[event.key];

      if (direction && event.altKey && !this.readOnly) {
         event.preventDefault();
         this.move(uid, direction);
      }
   }

   say(message) {
      this.status.textContent = message;
   }
}

customElements.define('peak-form-editor', PeakFormEditor);
