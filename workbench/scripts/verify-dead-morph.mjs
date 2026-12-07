import { openPage, checker } from './lib/cdp.mjs';

/*
 * Save, and leave before the answer is back.
 *
 * Livewire morphs the component a response belongs to whether or not it is
 * still on the page. Leave by wire:navigate while a save is in flight and the
 * morph runs over the old page after Alpine has torn it down: the clone of every
 * element that had state inherits a scope stack without its own data, and its
 * bindings throw ("display is not defined" from the wheel picker, "typing is not
 * defined" from the date picker). Invisible, since the tree is out of the
 * document, but a console full of errors on an ordinary save-and-go.
 *
 * The answer is held here until the next page has replaced this one, so the
 * dead morph happens on every run rather than when the machine is busy enough.
 * Asserted both ways: the morph did reach a torn-down element (or the driver
 * proves nothing), and nothing threw.
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # background
 *   node workbench/scripts/verify-dead-morph.mjs
 */
const base = process.env.PREVIEW_BASE ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews`;
const { check, finish } = checker();

// Leaving asks nothing: the form's in-flight hold is not what this is about.
const preload = `window.confirm = () => true;`;

const { eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url: `${base}/resource-edit`, shotPrefix: 'dead-morph', width: 1300, height: 900, preload,
});

const form = `document.querySelector('form[x-data^="wireUnsavedChanges"]')`;
const field = `document.getElementById('data.number')`;

try {
  await waitFor(`!! ${field} && !! ${form}?._x_dataStack`);
  check('the edit page carries the pickers whose bindings threw', await eval_(
    `!! document.querySelector('[x-data^="wireWheelPicker"]') && !! document.querySelector('[x-data^="wireDateTimePicker"]')`,
  ));

  // Hold the save's answer, and count the clones made of elements that have
  // already left the document: the dead morph this driver is about.
  await eval_(`(() => {
    window.__held = [];
    window.__deadClones = 0;
    const original = window.fetch;
    window.fetch = (...args) => {
      const promise = original(...args);
      if (! String(args[1]?.body ?? '').includes('"save"')) return promise;
      return new Promise((resolve, reject) => window.__held.push(() => promise.then(resolve, reject)));
    };
    Alpine.interceptClone((from) => { if (from?.nodeType === 1 && ! from.isConnected) window.__deadClones++; });
  })()`);

  await eval_(`(() => { const i = ${field}; i.value = i.value; i.dispatchEvent(new Event('input', { bubbles: true })); })()`);
  await eval_(`${form}.requestSubmit()`);
  await waitFor('window.__held.length === 1');
  check('the save is on its way and held', await eval_('window.__held.length') === 1);

  // Leave while it is out.
  await eval_(`Livewire.navigate('${base}/resource-list')`);
  await waitFor(`location.pathname.endsWith('/resource-list') && ! document.querySelector('[x-data^="wireWheelPicker"]')`);
  check('the next page has replaced this one', await eval_(`location.pathname`) === '/previews/resource-list');

  // Now the answer, into a page that is gone.
  await eval_('window.__held.splice(0).forEach((release) => release())');
  const reached = await waitFor('window.__deadClones > 0').catch(() => false);
  check('the late answer was morphed over the torn-down page', !! reached, String(await eval_('window.__deadClones')));

  // Errors surface on Alpine's next tick; give them one.
  await new Promise((resolve) => setTimeout(resolve, 400));
  check('and nothing on it was evaluated against a scope it no longer has', ! consoleErrors.some((e) => /is not defined/.test(e)), consoleErrors.slice(0, 2).join(' | '));

  await shot('01-left');
} catch (error) {
  check('driver ran to completion', false, String(error).split('\n')[0]);
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
