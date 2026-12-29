/** Children are added as text, so nothing a person types is read as HTML. */
export function h(tag, attributes = {}, ...children) {
   const element = document.createElement(tag);

   for (const [name, value] of Object.entries(attributes)) {
      if (name.startsWith('on')) {
         element.addEventListener(name.slice(2), value);
      } else if (typeof value === 'boolean') {
         element.toggleAttribute(name, value);
      } else if (value !== null && value !== undefined) {
         element.setAttribute(name, value);
      }
   }

   element.append(...children.filter((child) => child !== null && child !== undefined));

   return element;
}

/** `crypto.randomUUID()` only exists on HTTPS and localhost. */
export function uuid() {
   const bytes = crypto.getRandomValues(new Uint8Array(16));
   bytes[6] = (bytes[6] & 0x0f) | 0x40;
   bytes[8] = (bytes[8] & 0x3f) | 0x80;

   const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');

   return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}
