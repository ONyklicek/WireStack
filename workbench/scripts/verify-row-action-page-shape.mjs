import { openPage, checker } from './lib/cdp.mjs';

/*
 * A row action that moves the page answers with the page
 * (/previews/table-selection-row-delete — 40 rows, 20 a page, selectable, a
 * Remove and a Pause row action).
 *
 * A row's button sits in the `data-region` island, and Livewire answers a call
 * from inside an island with that island alone. The table wrapper outside it
 * carries the page's selectable keys and the matching count (`data-page-keys`,
 * `data-matching`) and the "select all N matching" strip drawn from them. A
 * delete moves both, and an island answer left them as they were: the strip
 * kept offering the old count. The server now takes the full render when an
 * action changed the page's keys or its count, and keeps the island answer
 * when the action changed a row and nothing else.
 *
 * What is checked after the delete is what a user then does: tick the page,
 * escalate to every matching record, and walk the rows with the keyboard —
 * each must work from the page as it is now (Record 21 moved up onto page 1).
 *
 * Usage:
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # in background
 *   node workbench/scripts/verify-row-action-page-shape.mjs
 */

const url = process.env.PREVIEW_URL ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews/table-selection-row-delete`;

const { eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url, shotPrefix: 'row-action-page-shape', width: 1400, height: 1200, settle: 2500,
});

const { check, finish } = checker();

try {
  await eval_(`
    window.$q = (s) => document.querySelector(s);
    window.root = () => $q('[data-selection-root]');
    window.sel = () => Alpine.$data(root());
    window.ctrl = () => Alpine.$data($q('tbody[x-data^="wireRecordActions"]'));
    window.rows = () => [...$q('tbody[x-data^="wireRecordActions"]').children].filter((el) => el.matches('tr[data-row-key]'));
    window.domKeys = () => rows().map((r) => r.dataset.rowKey);
    window.fireKey = (el, key, opts) => el.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...(opts || {}) }));
    window.rowAction = (key, name) => $q('tr[data-row-key="' + key + '"] [wire\\\\:click*="' + name + '"]');

    // What each answer carried, recorded once Livewire has merged and morphed it.
    window.__answers = [];
    Livewire.interceptMessage(({ onSuccess, onFinish }) => {
      let effects = null;
      onSuccess(({ payload }) => { effects = payload?.effects ?? null; });
      onFinish(() => {
        window.__answers.push({
          html: typeof effects?.html === 'string',
          islands: (effects?.islandFragments ?? []).length,
        });
      });
    });
    true;
  `);

  check('the table is up with 20 rows on page 1 of 40 matching',
    await waitFor(`(() => { try { return rows().length === 20 && sel().matching === 40; } catch { return false; } })()`));

  // ── A row change keeps the island answer ────────────────────────────────
  await eval_(`rowAction('2', 'pause').click()`);
  const paused = await waitFor('window.__answers.length === 1');
  const pauseAnswer = JSON.parse(await eval_('JSON.stringify(window.__answers[0] ?? null)'));
  check('a row action that changes only its row is answered with the island alone',
    paused && pauseAnswer?.html === false && pauseAnswer?.islands >= 1, JSON.stringify(pauseAnswer));

  // ── A delete moves the page, and the answer is the page ─────────────────
  await eval_(`rowAction('1', 'remove').click()`);
  const removed = await waitFor(`window.__answers.length === 2 && ! domKeys().includes('1')`);
  const removeAnswer = JSON.parse(await eval_('JSON.stringify(window.__answers[1] ?? null)'));
  check('the delete is answered with the full render', removed && removeAnswer?.html === true, JSON.stringify(removeAnswer));

  const shape = JSON.parse(await eval_(`JSON.stringify({
    wrapperKeys: JSON.parse(root().dataset.pageKeys),
    wrapperMatching: root().dataset.matching,
    syncKeys: JSON.parse($q('[data-selection-sync]').dataset.pageKeys),
    dom: domKeys(),
    matching: sel().matching,
  })`));
  check('the wrapper carries the page as it is now, not as it was',
    shape.wrapperMatching === '39'
      && JSON.stringify(shape.wrapperKeys) === JSON.stringify(shape.dom)
      && JSON.stringify(shape.wrapperKeys) === JSON.stringify(shape.syncKeys)
      && ! shape.wrapperKeys.includes('1') && shape.wrapperKeys.includes('21'),
    JSON.stringify({ wrapperMatching: shape.wrapperMatching, first: shape.wrapperKeys[0], last: shape.wrapperKeys.at(-1), dom: shape.dom.length }));
  check('the selection reads 39 matching records', shape.matching === 39, `matching=${shape.matching}`);

  // ── Tick the page: the new page's keys, Record 21 included ──────────────
  await eval_(`$q('[data-testid="table-select-all"], thead input[type=checkbox]').click()`);
  const ticked = await waitFor(`sel().selected.length === 20`);
  const page = JSON.parse(await eval_(`JSON.stringify({ selected: [...sel().selected].sort(), dom: [...domKeys()].sort() })`));
  check('the header checkbox selects the page as it is now',
    ticked && JSON.stringify(page.selected) === JSON.stringify(page.dom) && ! page.selected.includes('1'),
    `selected=${page.selected.length}`);

  const strip = await eval_(`$q('[data-testid="table-select-all-matching"]')?.innerText ?? ''`);
  check('the escalation offers the 39 records that match now', /\b39\b/.test(strip) && ! /\b40\b/.test(strip), strip);

  await eval_(`$q('[data-testid="table-select-all-matching"]').click()`);
  const all = await waitFor(`sel().selectsAll && sel().selectedCount === 39`);
  check('select-all-matching covers 39 records', all,
    await eval_(`JSON.stringify({ mode: sel().mode, count: sel().selectedCount })`));

  await shot('after-delete-all-matching');

  // ── Keyboard: the rows the page holds now ───────────────────────────────
  await eval_(`sel().deselectAll ? sel().deselectAll() : null`);
  await eval_(`rows()[0].querySelector('[data-testid="table-cell-name"]')?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }))`);
  await waitFor(`ctrl().activeKey === domKeys()[0]`, { timeout: 3000 });
  await eval_(`fireKey(rows()[0], 'ArrowDown')`);
  const down = await waitFor(`ctrl().activeKey === domKeys()[1]`, { timeout: 3000 });
  await eval_(`fireKey(rows()[1], 'End')`);
  const end = await waitFor(`ctrl().activeKey === '21'`, { timeout: 3000 });
  check('arrow keys walk the page as it is now, down to the row that moved up',
    down && end, await eval_(`JSON.stringify({ active: ctrl().activeKey, first: domKeys()[0], last: domKeys().at(-1) })`));
} catch (error) {
  check('driver ran to the end', false, error.message);
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
