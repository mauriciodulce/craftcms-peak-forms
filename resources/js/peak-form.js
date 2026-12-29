import { Turnstile } from './turnstile.js';

const CREATED = 201;
const NO_CONTENT = 204;
const EXPLAINED = [422, 429];

const HIDDEN = 'position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap';

const copy = (template) => template.content.cloneNode(true).firstElementChild;

class PeakForm extends HTMLElement {
   #form;
   #status;
   #announcer;
   #turnstile;
   #sending = false;
   #checks = new Map();

   connectedCallback() {
      const form = this.querySelector('form');

      if (!form || this.#form) {
         return;
      }

      this.#form = form;
      this.#form.noValidate = true;
      this.#form.addEventListener('submit', (event) => this.#submit(event));
      this.#form.addEventListener('change', (event) => this.#check(event.target.closest('[data-peak-field]')));
      this.#form.addEventListener('focusout', (event) => this.#leaveDate(event.target));
      this.#form.addEventListener('click', (event) => this.#followError(event));

      const container = this.querySelector('[data-peak-turnstile]');

      if (container) {
         this.#turnstile = new Turnstile(container);
         this.#form.addEventListener('focusin', () => this.#turnstile.start(), { once: true });
      }

      this.#status = this.#addRegion('peak-form-status');
      this.#announcer = this.#addRegion('peak-form-announcer');
      // In here, because a site can leave the stylesheet out.
      this.#announcer.style.cssText = HIDDEN;
   }

   #addRegion(className) {
      const region = document.createElement('p');
      region.className = className;
      region.setAttribute('role', 'status');
      this.append(region);

      return region;
   }

   /** The views of a site can have another button, or none. */
   get #button() {
      return [...this.#form.elements].find(({ type }) => type === 'submit');
   }

   /** The browser reads a half-typed date as empty, so it goes as something that the server refuses. */
   #answers() {
      const answers = new FormData(this.#form);
      [...this.#form.elements]
         .filter(({ validity }) => validity?.badInput)
         .forEach(({ name }) => answers.set(name, '?'));

      return answers;
   }

   #post(body, options = {}) {
      return fetch(this.#form.getAttribute('action'), {
         ...options,
         method: 'POST',
         body,
         headers: { Accept: 'application/json', ...options.headers },
      });
   }

   async #submit(event) {
      event.preventDefault();

      if (this.#sending) {
         return;
      }

      this.#setSending(true);
      this.#checks.forEach((check) => check.abort());

      try {
         await this.#turnstile?.ready();
         const response = await this.#post(this.#answers());

         if (response.status === CREATED) {
            this.#showSuccess();
            return;
         }

         this.#showErrors(EXPLAINED.includes(response.status) ? await response.json() : {});
      } catch {
         this.#showErrors({});
      } finally {
         this.#setSending(false);
      }
   }

   #setSending(sending) {
      this.#sending = sending;
      this.#status.textContent = sending ? this.dataset.sending : '';
      this.#announcer.textContent = '';

      if (this.#button) {
         // A disabled button would lose the focus.
         setOrRemove(this.#button, 'aria-disabled', sending && 'true');
      }
   }

   /** Asks the server about one field. If that fails, it is checked again with the whole form. */
   async #check(field) {
      const handle = field?.dataset.peakField;

      // An error that appears while the button is pressed would move it from under the pointer.
      if (!handle || this.#sending || this.#button?.matches(':active')) {
         return;
      }

      this.#checks.get(handle)?.abort();
      const check = new AbortController();
      this.#checks.set(handle, check);

      const body = new FormData();
      const names = [`answers[${handle}]`, `answers[${handle}][]`];
      [...this.#answers()].filter(([name]) => names.includes(name)).forEach((entry) => body.append(...entry));

      try {
         const response = await this.#post(body, {
            signal: check.signal,
            headers: { Precognition: 'true', 'Precognition-Validate-Only': `answers.${handle}` },
         });

         if (response.status === NO_CONTENT) {
            this.#showCheck(field, '');
         } else if (response.status === 422) {
            this.#showCheck(field, (await response.json()).errors[handle] ?? '');
         }
      } catch {
         // See above.
      }
   }

   /** A date that stays empty for the browser does not fire `change`. */
   #leaveDate(input) {
      if (input.type === 'date' && (input.validity.badInput || input.hasAttribute('aria-invalid'))) {
         this.#check(input.closest('[data-peak-field]'));
      }
   }

   #showCheck(field, message) {
      this.#setError(field, message);
      this.#announcer.textContent = message;
      const link = this.querySelector(`[data-peak-error-for="${field.dataset.peakField}"] a`);

      if (link) {
         link.textContent = message;
      }
   }

   #showSuccess() {
      const message = copy(this.querySelector('[data-peak-success-template]'));
      this.#turnstile?.remove();
      this.replaceChildren(message);
      message.focus();
   }

   #showErrors({ message = this.dataset.failed, errors = {} }) {
      this.querySelectorAll('[data-peak-field]').forEach((field) =>
         this.#setError(field, errors[field.dataset.peakField] ?? ''),
      );
      this.querySelector('[data-peak-summary]')?.remove();

      const template = this.querySelector('[data-peak-summary-template]');
      const summary = copy(template);
      const list = summary.querySelector('[data-peak-errors]');
      const item = list.firstElementChild;

      summary.querySelector('[data-peak-message]').textContent = message;
      list.replaceChildren(
         ...Object.entries(errors).map(([handle, error]) => {
            const entry = item.cloneNode(true);
            entry.dataset.peakErrorFor = handle;
            entry.querySelector('a').href = `#${this.#form.id}-${handle}`;
            entry.querySelector('a').textContent = error;
            return entry;
         }),
      );

      if (!list.children.length) {
         list.remove();
      }

      template.after(summary);
      summary.focus();

      // An extension may have filled it in for a real person, who can now try again.
      this.querySelectorAll('[data-peak-honeypot]').forEach((input) => (input.value = ''));
      this.#turnstile?.reset();
   }

   #setError(field, message) {
      const template = field.querySelector('[data-peak-error-template]');
      field.querySelector('[data-peak-error]')?.remove();

      const error = copy(template);
      const described = field.matches('[data-peak-described]') ? field : field.querySelector('[data-peak-described]');
      const ids = new Set((described.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean));

      if (message) {
         (error.matches('[data-peak-message]') ? error : error.querySelector('[data-peak-message]')).textContent =
            message;
         template.before(error);
         ids.add(error.id);
      } else {
         ids.delete(error.id);
         this.#dropFromSummary(field.dataset.peakField);
      }

      setOrRemove(described, 'aria-describedby', [...ids].join(' '));
      const marked = field.matches('[data-peak-invalid]') ? [field] : field.querySelectorAll('[data-peak-invalid]');
      marked.forEach((element) => setOrRemove(element, 'aria-invalid', message && 'true'));
   }

   #dropFromSummary(handle) {
      const summary = this.querySelector('[data-peak-summary]');
      summary?.querySelector(`[data-peak-error-for="${handle}"]`)?.remove();

      if (summary?.querySelector('[data-peak-errors]')?.children.length === 0) {
         summary.remove();
      }
   }

   /** Not every browser moves the focus to the target of a link. */
   #followError(event) {
      const id = event.target.closest('[data-peak-error-for] a')?.getAttribute('href').slice(1);

      if (id) {
         event.preventDefault();
         document.getElementById(id)?.focus();
      }
   }
}

function setOrRemove(element, name, value) {
   if (value) {
      element.setAttribute(name, value);
   } else {
      element.removeAttribute(name);
   }
}

customElements.define('peak-form', PeakForm);
