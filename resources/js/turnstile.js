const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
const LONGEST_WAIT = 10_000;

let api;

function load() {
   api ??= new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = SCRIPT;
      script.addEventListener('load', () => resolve(window.turnstile));
      script.addEventListener('error', () => {
         api = undefined;
         script.remove();
         reject(new Error('Turnstile did not load.'));
      });
      document.head.append(script);
   });

   return api;
}

export class Turnstile {
   #container;
   #widget;
   #started = false;
   #waiting = [];

   constructor(container) {
      this.#container = container;
   }

   /** Cloudflare hears about the visitor only when they start filling the form in. */
   start() {
      if (this.#started) {
         return;
      }

      this.#started = true;
      load()
         .then((turnstile) => {
            this.#widget = turnstile.render(this.#container, {
               sitekey: this.#container.dataset.sitekey,
               theme: this.#container.dataset.theme,
               size: this.#container.clientWidth < 300 ? 'compact' : 'flexible',
               callback: () => this.#stopWaiting(),
               'error-callback': () => this.#stopWaiting(),
            });
         })
         .catch(() => {
            this.#started = false;
            this.#stopWaiting();
         });
   }

   /** Resolves with or without a token: the server has the last word. */
   ready() {
      if (this.#container.querySelector('[name="cf-turnstile-response"]')?.value) {
         return Promise.resolve();
      }

      this.start();

      return new Promise((resolve) => {
         this.#waiting.push(resolve);
         setTimeout(resolve, LONGEST_WAIT);
      });
   }

   /** Each token works only once. */
   reset() {
      if (this.#widget) {
         window.turnstile.reset(this.#widget);
      }
   }

   remove() {
      if (this.#widget) {
         window.turnstile.remove(this.#widget);
      }
   }

   #stopWaiting() {
      this.#waiting.splice(0).forEach((resolve) => resolve());
      return true;
   }
}
