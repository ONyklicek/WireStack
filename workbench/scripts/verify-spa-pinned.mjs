import { openPage, checker } from './lib/cdp.mjs';

/*
 * CDP driver for pinned columns on a page reached by `wire:navigate`.
 *
 * A pinned cell is `position: sticky`, and its `left` is the sum of the widths
 * of the pinned cells before it — measured in the browser by
 * wire-table-columns.js and written onto every cell. A morph puts the server's
 * styles back and drops those offsets, so the bundle measures again after each
 * one, from a `morph.updated` hook.
 *
 * It installed that hook from a `livewire:init` listener alone. `livewire:init`
 * fires once per document, so the bundle arriving with a page that a
 * `wire:navigate` lands on — page A ships no table bundle at all — never heard
 * it: the offsets were right after the navigate and gone after the first sort,
 * leaving the pinned column painted over by whatever scrolled under it.
 *
 * Fixtures: /previews/spa-navigate (page A) → /previews/spa-navigate-pinned.
 *
 * Exit code 0 = all checks passed; 1 = a check failed; 2 = driver error.
 */

const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const url = process.env.PREVIEW_URL ?? `${origin}/previews/spa-navigate`;

const { eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url, shotPrefix: 'spa-pinned', width: 900, height: 900, settle: 3000,
});
const { check, finish } = checker();

try {
  const coldBundle = await eval_('!! window.__wireTableColumns');
  check('page A carries no column bundle, so page B\'s arrives with the navigate',
    coldBundle === false, `__wireTableColumns on page A: ${coldBundle}`);

  await eval_(`Livewire.navigate('/previews/spa-navigate-pinned'); true`);
  await waitFor('!! document.querySelector("table[data-wire-pinned] tbody tr[data-row-key]")', { timeout: 15000 });

  await eval_(`
    window.pinnedCells = () => [...document.querySelectorAll('table[data-wire-pinned] > tbody > tr > td[data-pinned]')];
    window.offsetsSet = () => pinnedCells().length > 0 && pinnedCells().every((td) => td.style.left !== '');
    window.firstName = () => document.querySelector('table[data-wire-pinned] > tbody > tr[data-row-key] td[data-pinned]')?.textContent.trim();
    true;
  `);

  await waitFor('offsetsSet()', { timeout: 5000 });
  check('the bundle arrived with the navigate and pinned the column',
    await eval_('!! window.__wireTableColumns && offsetsSet()'),
    `${await eval_('pinnedCells().length')} pinned cells, left=${await eval_('pinnedCells()[0]?.style.left')}`);
  await shot('01-navigated');

  // A sort re-renders the rows: every cell's style goes back to the server's.
  const before = await eval_('firstName()');
  await eval_(`(() => {
    const button = [...document.querySelectorAll('table[data-wire-pinned] thead [wire\\\\:click]')]
      .find((el) => (el.getAttribute('wire:click') || '').includes("sortTable('name')"));
    button?.click();
    return !! button;
  })()`);
  await waitFor(`firstName() !== ${JSON.stringify(before)}`, { timeout: 6000 });
  const sorted = await eval_('firstName()');
  check('the sort re-rendered the rows', sorted !== before, `${before} → ${sorted}`);

  const settled = await waitFor('offsetsSet()', { timeout: 3000 });
  check('the pinned offsets are measured again after the morph',
    !! settled, `${await eval_('pinnedCells().filter((td) => td.style.left === "").length')} of ${await eval_('pinnedCells().length')} cells without an offset`);
  await shot('02-sorted');
} catch (error) {
  console.error(error);
  process.exitCode = 2;
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
