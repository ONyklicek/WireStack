import { openPage, checker } from './lib/cdp.mjs';

/*
 * Restoring a draft, and typing before the server has it.
 *
 * Restore is a $wire.$set: the inputs show the draft at once, the server has it
 * a roundtrip later, and its answer is written over the form's state. Typing in
 * between was lost, and a save sent in between wrote the draft instead of what
 * was on screen. The form is now inert until that answer is back.
 *
 * Every answer is held 800ms here, a slow connection, so the window is there on
 * every run. The typing goes through the keyboard (Input.insertText into what
 * has focus), the way a person's would: setting .value from script would pass
 * through `inert` and prove nothing.
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # background
 *   node workbench/scripts/verify-draft-restore-race.mjs
 */
const base = process.env.PREVIEW_BASE ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews`;
const { check, finish } = checker();

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url: `${base}/resource-edit-draft`, shotPrefix: 'draft-restore-race', width: 1300, height: 900,
});

const form = `document.querySelector('form[x-data^="wireUnsavedChanges"]')`;
const field = `document.getElementById('data.number')`;
const ready = `!! ${field} && !! ${form}?._x_dataStack`;
const banner = `(() => { const b = document.querySelector('[data-testid=form-draft-banner]'); return !! b && getComputedStyle(b).display !== 'none'; })()`;
const reload = async () => {
  await eval_('window.__beforeReload = true');
  await page('Page.reload');
  await waitFor(`! window.__beforeReload && ${ready}`);
};

try {
  await waitFor(ready);
  await eval_(`Object.keys(localStorage).filter((k) => k.startsWith('wire-draft:')).forEach((k) => localStorage.removeItem(k))`);
  await reload();
  const original = await eval_(`${field}.value`);
  const draft = `${original}-draft`;

  // A draft, kept as the page goes away, offered when it comes back.
  await eval_(`(() => { const i = ${field}; i.value = ${JSON.stringify(draft)}; i.dispatchEvent(new Event('input', { bubbles: true })); })()`);
  await eval_(`window.dispatchEvent(new Event('beforeunload', { cancelable: true }))`);
  await reload();
  await waitFor(banner);
  check('the draft is offered', await eval_(banner));

  // A slow connection: every answer arrives 800ms late.
  await eval_(`(() => {
    window.__inflight = 0;
    const original = window.fetch;
    window.fetch = (...args) => {
      window.__inflight++;
      return original(...args)
        .then((response) => new Promise((resolve) => setTimeout(() => resolve(response), 800)))
        .finally(() => { window.__inflight--; });
    };
  })()`);

  await eval_(`document.querySelector('[data-testid=form-draft-restore]').click()`);
  check('while the server has not answered, the form is inert', await eval_(`${form}.inert === true && ${form}.getAttribute('aria-busy') === 'true'`));

  // A person clicks into the field and types, mid-roundtrip.
  await eval_(`${field}.focus()`);
  check('and its field cannot take focus', await eval_(`document.activeElement !== ${field}`));
  await page('Input.insertText', { text: 'X' });
  check('so nothing typed reaches it', await eval_(`${field}.value`) === draft, await eval_(`${field}.value`));
  await shot('01-restoring');

  await waitFor(`window.__inflight === 0 && ! ${form}.inert`);
  check('once the answer is back the form is live again', await eval_(`! ${form}.inert && ${form}.getAttribute('aria-busy') !== 'true'`));
  check('holding the draft', await eval_(`${field}.value`) === draft, await eval_(`${field}.value`));

  // Typed now, it stays; saved now, it is what is written.
  const mine = `${original}-mine`;
  await eval_(`${field}.focus()`);
  await eval_(`${field}.select()`);
  await page('Input.insertText', { text: mine });
  await eval_(`${form}.requestSubmit()`);
  await waitFor(`window.__inflight === 0 && ! Object.keys(localStorage).some((k) => k.startsWith('wire-draft:'))`);
  check('what was typed after the restore is what stays on screen', await eval_(`${field}.value`) === mine, await eval_(`${field}.value`));

  await reload();
  check('and what was saved', await eval_(`${field}.value`) === mine, await eval_(`${field}.value`));

  // Put the record back the way the other drivers expect it.
  await eval_(`(() => { const i = ${field}; i.value = ${JSON.stringify(original)}; i.dispatchEvent(new Event('input', { bubbles: true })); })()`);
  await eval_(`(() => {
    window.__inflight = 0; window.__sent = 0;
    const original = window.fetch;
    window.fetch = (...args) => { window.__inflight++; window.__sent++; return original(...args).finally(() => { window.__inflight--; }); };
  })()`);
  await eval_(`${form}.requestSubmit()`);
  await waitFor('window.__sent > 0 && window.__inflight === 0');
  await eval_(`Object.keys(localStorage).filter((k) => k.startsWith('wire-draft:')).forEach((k) => localStorage.removeItem(k))`);
} catch (error) {
  check('driver ran to completion', false, String(error).split('\n')[0]);
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
