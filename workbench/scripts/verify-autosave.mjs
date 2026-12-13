import { openPage, checker, until, sleep } from './lib/cdp.mjs';

/*
 * Autosave in the browser (`wireAutosave` + `InteractsWithAutosave`).
 *
 * Pest proves what the server answers; only a browser shows *when* it is asked:
 *  - a change typed and typed back is never sent;
 *  - a change is sent once typing stops, the indicator walks pending → saving →
 *    saved, and the record holds the new value;
 *  - a save made elsewhere in between turns the next autosave into a conflict:
 *    the indicator says so, and the other save is not overwritten;
 *  - after a conflict nothing more is sent.
 */

const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const base = process.env.PREVIEW_BASE ?? `${origin}/previews`;
const { check, finish } = checker();

const p = await openPage({ url: `${base}/autosave`, shotPrefix: 'autosave', settle: 500 });
const { page, eval_, shot, shotDir, consoleErrors, badResponses, close } = p;

const stored = async () => (await (await fetch(`${base}/autosave/state`)).json()).title;
const status = () => eval_(`document.querySelector('[data-testid="form-autosave"]')?.dataset.status ?? null`);

// Count the autosave calls the page makes.
await eval_(`(() => {
  window.__autosaves = 0;
  Livewire.interceptRequest(({ request }) => {
    try {
      const body = JSON.parse(request.options?.body ?? request.body ?? '{}');
      (body.components ?? []).forEach((c) => (c.calls ?? []).forEach((call) => { if (call.method === 'autosave') window.__autosaves++ }));
    } catch (e) {}
  });
})()`).catch(() => null);

const input = `document.querySelector('input[wire\\\\:model="data.title"], input[wire\\\\:model\\\\.blur="data.title"], input[id$="title"]')`;

const typeTitle = async (value) => {
  await eval_(`(() => { const el = ${input}; el.focus(); el.select(); })()`);
  await page('Input.insertText', { text: value });
};

const original = await stored();
check('the preview loads with the indicator idle', (await status()) === 'idle', String(await status()));

// ── typed and typed back: nothing is sent ──
const firstValue = await eval_(`${input}.value`);
await typeTitle(firstValue + ' x');
await typeTitle(firstValue);
await sleep(1600);
check('a change typed back is never sent', (await stored()) === original && (await status()) !== 'saving', `status ${await status()}`);

// ── a real change: pending → saved, stored ──
await typeTitle('Autosaved title');
const sawPending = await until(async () => ['pending', 'saving'].includes(await status()), { timeout: 2000 }).catch(() => false);
check('the indicator shows the unsaved change', !! sawPending);

const saved = await until(async () => (await status()) === 'saved', { timeout: 8000 }).catch(() => false);
check('the indicator reaches saved', !! saved, String(await status()));
check('the record holds the autosaved value', (await stored()) === 'Autosaved title', await stored());
await shot('saved');

// ── somebody else saves: conflict, theirs kept ──
await fetch(`${base}/autosave/touch`);
await typeTitle('Would overwrite');

const conflict = await until(async () => (await status()) === 'conflict', { timeout: 8000 }).catch(() => false);
check('a save made elsewhere turns the autosave into a conflict', !! conflict, String(await status()));
check('the conflict says so on the page', (await eval_(`document.querySelector('[data-testid="form-autosave-status"]').textContent`)).length > 0);
check('the other save is not overwritten', (await stored()) === 'Changed elsewhere', await stored());
await shot('conflict');

// ── after a conflict, nothing more is sent ──
await typeTitle('Still mine');
await sleep(1600);
check('nothing is written after a conflict', (await stored()) === 'Changed elsewhere' && (await status()) === 'conflict');

finish({ consoleErrors, badResponses, shotDir });
await close();
