import assert from 'node:assert/strict';
import { beforeEach, mock, test } from 'node:test';

let scripts;
let options;
let container;

beforeEach(() => {
   scripts = [];
   options = undefined;
   container = { dataset: { sitekey: 'key', theme: 'auto' }, clientWidth: 600, querySelector: () => container.input };
   globalThis.window = {
      turnstile: { render: mock.fn((element, given) => ((options = given), 'widget')), reset: mock.fn() },
   };
   globalThis.document = {
      createElement: () => Object.assign(new EventTarget(), { remove() {} }),
      head: { append: (script) => scripts.push(script) },
   };
});

const settle = () => new Promise((resolve) => setImmediate(resolve));

async function widget() {
   // Each test needs its own copy, because the module loads Cloudflare's script once.
   const { Turnstile } = await import(`../../resources/js/turnstile.js?${Math.random()}`);
   return new Turnstile(container);
}

test('loads nothing until the visitor starts, and then only once', async () => {
   const turnstile = await widget();
   assert.equal(scripts.length, 0);

   turnstile.start();
   turnstile.start();
   scripts[0].dispatchEvent(new Event('load'));
   await settle();

   assert.equal(scripts.length, 1);
   assert.equal(globalThis.window.turnstile.render.mock.callCount(), 1);
   assert.equal(options.sitekey, 'key');
});

test('waits for the token, and not at all when it is there', async () => {
   const turnstile = await widget();
   const ready = turnstile.ready();
   scripts[0].dispatchEvent(new Event('load'));
   await settle();
   options.callback();
   await ready;

   container.input = { value: 'token' };
   await turnstile.ready();
});

test('lets the form go on when Cloudflare cannot be loaded, and tries again later', async () => {
   const turnstile = await widget();
   const ready = turnstile.ready();
   scripts[0].dispatchEvent(new Event('error'));
   await ready;

   turnstile.start();
   assert.equal(scripts.length, 2);
});

test('fits a narrow form and renews its token', async () => {
   container.clientWidth = 280;
   const turnstile = await widget();
   turnstile.reset();
   turnstile.start();
   scripts[0].dispatchEvent(new Event('load'));
   await settle();
   turnstile.reset();

   assert.equal(options.size, 'compact');
   assert.deepEqual(globalThis.window.turnstile.reset.mock.calls[0].arguments, ['widget']);
});
