import { openPage, checker } from './lib/cdp.mjs';

/*
 * <x-wire::record-preview> on an edit page (EditInvoiceWithPreview).
 *
 * Only a browser can say this: the switcher resizes the frame, the frame keeps
 * its document while the page re-renders around it, a successful save reloads
 * it with what was saved, a save that fails validation does not, and the
 * PreviewAction slide-over draws the same frame — and lets go of its save
 * listener when it closes.
 *
 * Reloads are counted by the frame's `load` events, which fire on the host even
 * for a sandboxed, opaque-origin frame; what the frame was served is read back
 * from the fixture route, because the host cannot look inside it.
 */

const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const base = process.env.PREVIEW_BASE ?? `${origin}/previews`;
const { check, finish } = checker();

const { eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url: `${base}/resource-edit-preview`, shotPrefix: 'record-preview', width: 1300, height: 1000,
});

const section = `document.querySelector('[data-testid=panels-record-preview]')`;
const frame = `${section}?.querySelector('[data-testid=record-preview-frame]')`;
const field = `document.getElementById('data.number')`;
const form = `document.querySelector('form[wire\\\\:submit="save"]')`;
const served = () => eval_(`fetch(${JSON.stringify(`${origin}/previews/fixtures/invoice-frame-served`)}).then((r) => r.json())`);
const type = (value) => eval_(`(() => { const i = ${field}; i.value = ${JSON.stringify(value)}; i.dispatchEvent(new Event('input', { bubbles: true })); return true; })()`);
// Every Livewire message, counted when it has been merged and morphed in — not
// when its fetch settles, which is before either.
const settled = `window.__previewMessages.out === 0 && window.__previewMessages.done > window.__previewMessagesBefore`;
const mark = () => eval_('window.__previewMessagesBefore = window.__previewMessages.done');

try {
  await waitFor(`!! ${frame} && !! ${section}?._x_dataStack && !! window.Livewire`);
  await eval_(`(() => {
    window.__frameLoads = 0;
    ${frame}.addEventListener('load', () => window.__frameLoads++);
    window.__previewMessages = { out: 0, done: 0 };
    window.Livewire.interceptMessage(({ onFinish }) => {
      window.__previewMessages.out++;
      onFinish(() => { window.__previewMessages.out--; window.__previewMessages.done++; });
    });
    return true;
  })()`);

  const attrs = await eval_(`(() => { const f = ${frame}; return { sandbox: f.getAttribute('sandbox'), loading: f.getAttribute('loading'), referrer: f.getAttribute('referrerpolicy'), title: f.getAttribute('title'), src: f.getAttribute('src') }; })()`);
  check('the frame is sandboxed with scripts and without allow-same-origin',
    attrs.sandbox.includes('allow-scripts') && ! attrs.sandbox.includes('allow-same-origin'), JSON.stringify(attrs));
  check('it loads lazily, sends no referrer and has a title',
    attrs.loading === 'lazy' && attrs.referrer === 'no-referrer' && attrs.title !== '', JSON.stringify(attrs));
  check('the URL is the one the application built', attrs.src.endsWith('/previews/fixtures/invoice-frame/1'), attrs.src);

  // The switcher.
  const width = () => eval_(`Math.round(${frame}.getBoundingClientRect().width)`);
  const box = await eval_(`Math.round(${frame}.parentElement.getBoundingClientRect().width)`);
  await eval_(`${section}.querySelector('[data-testid=record-preview-device-mobile]').click()`);
  await waitFor(`Math.round(${frame}.getBoundingClientRect().width) === 375`).catch(() => {});
  check('Mobile draws the frame 375px wide', (await width()) === 375, String(await width()));
  check('and marks its button pressed',
    await eval_(`${section}.querySelector('[data-testid=record-preview-device-mobile]').getAttribute('aria-pressed') === 'true'
      && ${section}.querySelector('[data-testid=record-preview-device-desktop]').getAttribute('aria-pressed') === 'false'`));
  await eval_(`${section}.scrollIntoView({ block: 'start' })`);
  await shot('01-mobile');
  await eval_(`${section}.querySelector('[data-testid=record-preview-device-tablet]').click()`);
  await waitFor(`Math.round(${frame}.getBoundingClientRect().width) === Math.min(768, ${box})`).catch(() => {});
  check('Tablet draws it 768px wide, capped at its box', (await width()) === Math.min(768, box), `${await width()} in ${box}`);

  // A re-render that is not a save keeps the frame's document and its width.
  const original = await eval_(`${field}.value`);
  const loadsBefore = await eval_('window.__frameLoads');
  await mark();
  await type(`${original}-typed`);
  await eval_('window.Livewire.first().$commit()');
  await waitFor(settled).catch(() => {});
  check('a round trip that is not a save does not reload the frame', (await eval_('window.__frameLoads')) === loadsBefore);
  check('and keeps the chosen width', (await width()) === Math.min(768, box), String(await width()));

  // A save that fails validation reloads nothing.
  await type('');
  await mark();
  await eval_(`${form}.requestSubmit()`);
  await waitFor(settled).catch(() => {});
  await new Promise((resolve) => setTimeout(resolve, 400));
  check('a save that fails validation does not reload the frame', (await eval_('window.__frameLoads')) === loadsBefore);

  // A save that succeeds does, with what was saved.
  const saved = `${original}-P`;
  await type(saved);
  await mark();
  await eval_(`${form}.requestSubmit()`);
  await waitFor(`window.__frameLoads > ${loadsBefore}`).catch(() => {});
  check('a successful save reloads the frame', (await eval_('window.__frameLoads')) > loadsBefore);
  check('and the frame was served what was saved', (await served()).number === saved, JSON.stringify(await served()));
  await eval_(`${section}.scrollIntoView({ block: 'start' })`);
  await shot('02-saved');

  // The slide-over: the same frame, and its listener goes with it.
  await mark();
  await eval_(`document.querySelector('[data-testid=action-preview]').click()`);
  const sheetFrame = `[...document.querySelectorAll('[data-testid=record-preview-frame]')].find((f) => ! ${section}.contains(f))`;
  await waitFor(`!! (${sheetFrame}) && (${sheetFrame}).getBoundingClientRect().width > 0`).catch(() => {});
  check('Preview opens a slide-over with the frame', await eval_(`!! (${sheetFrame}) && (${sheetFrame}).getBoundingClientRect().width > 0`));
  await shot('03-slide-over');
  await mark();
  await eval_(`document.querySelector('[data-testid=slide-over-close]')?.click()`);
  await waitFor(`! (${sheetFrame})`).catch(() => {});
  await waitFor(settled).catch(() => {});
  check('closing it removes that frame', await eval_(`! (${sheetFrame})`));

  // Put the number back, and the page's own frame still reloads once per save.
  const loadsAfterSheet = await eval_('window.__frameLoads');
  await type(original);
  await mark();
  await eval_(`${form}.requestSubmit()`);
  await waitFor(`window.__frameLoads > ${loadsAfterSheet}`).catch(() => {});
  await waitFor(settled).catch(() => {});
  await new Promise((resolve) => setTimeout(resolve, 400));
  check('after the slide-over closed, a save reloads the page frame exactly once',
    (await eval_('window.__frameLoads')) === loadsAfterSheet + 1, String((await eval_('window.__frameLoads')) - loadsAfterSheet));
  check('the record is back as it was', (await served()).number === original, JSON.stringify(await served()));
} catch (error) {
  check('driver ran to completion', false, error.message);
} finally {
  finish({ consoleErrors, badResponses: badResponses.filter((r) => ! r.includes('favicon')), shotDir });
  await close();
}
