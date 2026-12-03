import { openPage, checker, sleep } from './lib/cdp.mjs';

/*
 * CDP driver for two tables listing the same records on one page.
 *
 * A row's context-menu panel is teleported to <body>, and once it is there the
 * only thing that says which row it belongs to is `data-record-menu="{key}"`.
 * Two tables over the same model render the same keys, so a lookup by key alone
 * answered for whichever table came first in the document: right-clicking a row
 * of the second table opened the FIRST table's panel, and its items ran against
 * the first table's component. The cell filter menu asked the document the same
 * question — "does this row have a record menu?" — and was put off by a menu
 * another table owned.
 *
 * The fixture is three tables over the same users:
 *   A  overview               — a row context menu
 *   B  record-actions         — a row context menu
 *   C  column-filters-popover — the cell filter menu, no row menu of its own
 *
 * Fixture: /previews/table-two-tables.
 *
 * Exit code 0 = all checks passed; 1 = a check failed; 2 = driver error.
 */

const url = process.env.PREVIEW_URL ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews/table-two-tables`;

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url, shotPrefix: 'two-tables', width: 1400, height: 1000, settle: 4000,
});
const { check, finish } = checker();

const rightClick = async ({ x, y }) => {
  await page('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y });
  await page('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'right', buttons: 2, clickCount: 1 });
  await page('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'right', buttons: 0, clickCount: 1 });
};

const escape = async () => {
  await page('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
  await page('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
};

/** Scroll a row (or one of its cells) into view and hand back its centre. */
const centreOf = async (expr) => JSON.parse(await eval_(`(() => {
  const el = ${expr};
  if (! el) return 'null';
  el.scrollIntoView({ block: 'center' });
  const r = el.getBoundingClientRect();
  return JSON.stringify({ x: Math.round(r.left + Math.min(r.width / 2, 120)), y: Math.round(r.top + r.height / 2) });
})()`));

try {
  await eval_(`
    window.tableOf = (id) => document.querySelector('[data-testid="' + id + '"]');
    window.rowsOf = (id) => [...(tableOf(id)?.querySelectorAll('table > tbody > tr[data-row-key]') ?? [])];
    window.rowOf = (id, key) => rowsOf(id).find((tr) => tr.dataset.rowKey === key) ?? null;
    window.panelOf = (row) => row?.querySelector(':scope > template[x-teleport]')?._x_teleport ?? null;
    window.shown = () => [...document.querySelectorAll('[data-record-menu]')].filter((p) => p.style.display !== 'none');
    true;
  `);

  await waitFor('rowsOf("twin-a").length > 0 && rowsOf("twin-b").length > 0 && rowsOf("twin-c").length > 0', { timeout: 15000 });

  const key = await eval_(`rowsOf('twin-b').map((tr) => tr.dataset.rowKey).find((k) => rowOf('twin-a', k) && rowOf('twin-c', k)) ?? null`);
  check('the three tables list a record in common', !! key, `key ${key}`);
  check('A and B each give that row a menu panel of its own',
    await eval_(`!! panelOf(rowOf('twin-a', ${JSON.stringify(key)})) && !! panelOf(rowOf('twin-b', ${JSON.stringify(key)}))
      && panelOf(rowOf('twin-a', ${JSON.stringify(key)})) !== panelOf(rowOf('twin-b', ${JSON.stringify(key)}))`));
  check('C has no row menu of its own',
    await eval_(`! rowOf('twin-c', ${JSON.stringify(key)}).querySelector(':scope > template[x-teleport]')`));
  await shot('01-loaded');

  // ── 1. B's row opens B's panel ─────────────────────────────────────────
  await rightClick(await centreOf(`rowOf('twin-b', ${JSON.stringify(key)}).querySelector('td[data-column]')`));
  await waitFor('shown().length > 0', { timeout: 4000 });

  check('right-clicking a row of the second table opens that row\'s own panel',
    await eval_(`shown().length === 1 && shown()[0] === panelOf(rowOf('twin-b', ${JSON.stringify(key)}))`),
    `${await eval_('shown().length')} shown; first table's panel shown: ${await eval_(`shown().includes(panelOf(rowOf('twin-a', ${JSON.stringify(key)})))`)}`);
  await shot('02-menu-b');

  await escape();
  await waitFor('shown().length === 0', { timeout: 3000 });

  // ── 2. A's row still opens A's panel ───────────────────────────────────
  await rightClick(await centreOf(`rowOf('twin-a', ${JSON.stringify(key)}).querySelector('td[data-column]')`));
  await waitFor('shown().length > 0', { timeout: 4000 });
  check('…and a row of the first table opens the first table\'s',
    await eval_(`shown().length === 1 && shown()[0] === panelOf(rowOf('twin-a', ${JSON.stringify(key)}))`));

  await escape();
  await waitFor('shown().length === 0', { timeout: 3000 });

  // ── 3. the open menu survives a morph of the other table ──────────────
  await rightClick(await centreOf(`rowOf('twin-b', ${JSON.stringify(key)}).querySelector('td[data-column]')`));
  await waitFor('shown().length > 0', { timeout: 4000 });
  await eval_(`Livewire.find(tableOf('twin-b').querySelector('[wire\\\\:id]').getAttribute('wire:id')).$refresh(); true`);
  await sleep(1500);
  check('B\'s menu re-opens on B\'s own panel after B re-renders',
    await eval_(`shown().length === 1 && shown()[0] === panelOf(rowOf('twin-b', ${JSON.stringify(key)}))`),
    `${await eval_('shown().length')} shown`);
  await escape();
  await waitFor('shown().length === 0', { timeout: 3000 });

  // ── 4. the cell filter menu is not put off by another table's menu ────
  const cell = `(() => {
    const row = rowOf('twin-c', ${JSON.stringify(key)});
    const table = row.closest('table');
    const head = [...table.querySelectorAll(':scope > thead > tr:first-child > th')];
    const at = head.findIndex((th) => th.dataset.cellFilter);
    return at >= 0 ? row.children[at] : null;
  })()`;
  check('C has a column the cell filter menu offers', await eval_(`!! ${cell}`));
  await rightClick(await centreOf(cell));
  await waitFor(`[...document.querySelectorAll('[data-testid="cell-filter-panel"]')].some((p) => p.style.display !== 'none')`, { timeout: 4000 });
  check('right-clicking a cell of C opens the cell filter menu, though A and B list the same record',
    await eval_(`[...document.querySelectorAll('[data-testid="cell-filter-panel"]')].some((p) => p.style.display !== 'none')`)
      && await eval_('shown().length === 0'));
  await shot('03-cell-filter');
  await escape();
} catch (error) {
  console.error(error);
  process.exitCode = 2;
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
