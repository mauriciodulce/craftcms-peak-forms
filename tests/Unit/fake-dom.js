import { setMaxListeners } from 'node:events';

setMaxListeners(0);

/** Only what the editor uses; it does not replace a browser. */
class FakeElement extends EventTarget {
   #attributes = new Map();
   children = [];
   parent = null;
   dataset = new Proxy(this, {
      get: (element, key) => element.getAttribute(attributeName(key)) ?? undefined,
      set: (element, key, value) => (element.setAttribute(attributeName(key), value), true),
      deleteProperty: (element, key) => (element.toggleAttribute(attributeName(key), false), true),
   });

   constructor(tag = '') {
      super();
      this.tag = tag;
   }

   get disabled() {
      return this.hasAttribute('disabled');
   }

   get textContent() {
      return this.children.map((child) => child.textContent ?? child).join('');
   }

   set textContent(text) {
      this.children = [text];
   }

   setAttribute(name, value) {
      this.#attributes.set(name, String(value));

      if (name === 'value') {
         this.value = String(value);
      }
   }

   getAttribute(name) {
      return this.#attributes.get(name) ?? null;
   }

   hasAttribute(name) {
      return this.#attributes.has(name);
   }

   toggleAttribute(name, force) {
      return force ? this.#attributes.set(name, '') && true : !this.#attributes.delete(name);
   }

   removeAttribute(name) {
      this.#attributes.delete(name);
   }

   remove() {
      this.parent.children = this.parent.children.filter((child) => child !== this);
   }

   append(...children) {
      for (const child of children) {
         if (child instanceof FakeElement) {
            child.parent?.children.includes(child) && child.remove();
            child.parent = this;
         }

         this.children.push(child);
      }
   }

   replaceChildren(...children) {
      this.children = [];
      this.append(...children);
   }

   attachShadow() {
      this.shadowRoot = new FakeElement('shadow');

      return this.shadowRoot;
   }

   all() {
      return this.children.flatMap((child) => (child instanceof FakeElement ? [child, ...child.all()] : []));
   }

   /** Understands `[name="value"]`, with or without a tag before it. */
   querySelector(selector) {
      const [, tag, name, value] = selector.match(/^(\w*)\[([\w-]+)="(.+)"\]$/);

      return this.all().find((item) => (!tag || item.tag === tag) && item.getAttribute(name) === value) ?? null;
   }

   focus() {
      this.root().activeElement = this;
   }

   select() {
      this.focus();
   }

   root() {
      return this.parent?.root() ?? this;
   }

   fire(type, properties = {}) {
      this.dispatchEvent(Object.assign(new Event(type, { cancelable: true }), properties));
   }
}

function attributeName(key) {
   return `data-${key.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`)}`;
}

const elements = new Map();
globalThis.HTMLElement = FakeElement;
globalThis.document = Object.assign(new EventTarget(), {
   createElement: (tag) => new FakeElement(tag),
   getElementById: () => null,
});
globalThis.customElements = { define: (name, constructor) => elements.set(name, constructor) };

export function mount(name, attributes, input) {
   const element = new (elements.get(name))();
   const hidden = new FakeElement('input');
   hidden.setAttribute('type', 'hidden');
   hidden.setAttribute('value', JSON.stringify(input));

   Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
   element.append(hidden);
   element.connectedCallback();

   return { element, root: element.shadowRoot, saved: () => JSON.parse(hidden.value) };
}
