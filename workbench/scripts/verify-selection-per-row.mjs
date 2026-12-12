import { openPage, checker } from './lib/cdp.mjs';

/*
 * Selection state, as each row shows it, through every way it changes.
 *
 * A selectable row asks `isSelected(key)` from four or five bindings: the row's
 * tint and `aria-selected`, the checkbox's `aria-checked`, its fill and its
 * tick. Those bindings depend on that row's own membership only, so ticking one
 * row re-runs one row's bindings rather than every row's. What has to stay
 * exactly as it was is what each row SHOWS, at every step:
 *
 *  - a tick, a header select-all, a deselect, from a real click;
 *  - across a page change, where the header is asked about a page it has not
 *    seen yet and the next tick on that page must reach it;
 *  - in all-matching mode, where `selected` holds the exclusions;
 *  - two writes in one task, where a row read between them must still end up
 *    showing the second;
 *  - and a server-side write (the bulk bar's escalation) that changes the array
 *    from Livewire rather than from the component.
 *
 * Every row is read from the DOM — the attribute and the class a user's
 * screen reader and eyes get — and compared with what the component says.
 */

const base = process.env.PREVIEW_BASE ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews`;
const { check, finish } = checker();

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url: `${base}/table-selection-gestures-paged`,
  shotPrefix: 'selection-per-row',
  width: 1400,
  height: 1200,
  settle: 500,
});

const helpers = `
  window.$q = (s) => document.querySelector(s);
  window.rows = () => [...$q('tbody[x-data]').children].filter((el) => el.matches('tr[data-row-key]'));
  window.sel = () => (window.wireEditableCells?.state ?? Alpine.$data)($q('[data-selection-root]'));
  window.box = (tr) => tr.querySelector('[data-testid="table-row-select"]');
  window.header = () => $q('[data-testid="table-select-all"]');
  // What the row SHOWS: aria-selected on the row, aria-checked + fill + tick on the box.
  window.shown = (tr) => {
    const b = box(tr);
    const tick = b.querySelector('[x-show]');
    return {
      row: tr.getAttribute('aria-selected'),
      tint: tr.classList.contains('bg-primary-50'),
      checked: b.getAttribute('aria-checked'),
      fill: b.classList.contains('bg-primary-600'),
      tick: !! tick && tick.style.display !== 'none',
    };
  };
  // Every row agrees with the component, on all five signals.
  window.mismatches = () => rows().filter((tr) => {
    const want = sel().isSelected(tr.dataset.rowKey);
    const s = shown(tr);
    return s.row !== String(want) || s.tint !== want || s.checked !== String(want) || s.fill !== want || s.tick !== want;
  }).map((tr) => tr.dataset.rowKey);
  window.selectedOnPage = () => rows().filter((tr) => box(tr).getAttribute('aria-checked') === 'true').map((tr) => tr.dataset.rowKey);
  window.settled = () => new Promise((r) => requestAnimationFrame(() => setTimeout(() => r(true), 0)));
  true;
`;

const boot = async () => {
  await waitFor(`!! window.Alpine && !! document.querySelector('[data-selection-root]') && document.querySelectorAll('tr[data-row-key]').length === 20`, { timeout: 15000 });
  await eval_(helpers);
};

try {
  await boot();
  check('the paged fixture shows 20 rows and nothing selected',
    await eval_(`rows().length === 20 && selectedOnPage().length === 0 && mismatches().length === 0`));

  // ── one tick ────────────────────────────────────────────────────────────
  // Records which rows a tick touches, from a MutationObserver on the body.
  await eval_(`(() => {
    window.__touched = new Set();
    window.__mo = new MutationObserver((list) => { for (const m of list) { const tr = (m.target.nodeType === 1 ? m.target : m.target.parentElement)?.closest?.('tr[data-row-key]'); if (tr) __touched.add(tr.dataset.rowKey); } });
    __mo.observe($q('tbody[x-data]'), { subtree: true, attributes: true, childList: true });
    return true;
  })()`);
  const k3 = await eval_(`rows()[3].dataset.rowKey`);
  await eval_(`box(rows()[3]).click()`);
  await waitFor(`selectedOnPage().length === 1`);
  await eval_('settled()');
  const one = JSON.parse(await eval_(`JSON.stringify({ shown: shown(rows()[3]), others: rows().filter((tr, i) => i !== 3).map(shown).filter((s) => s.checked !== 'false' || s.row !== 'false' || s.tint || s.fill || s.tick).length, header: header().getAttribute('aria-checked'), touched: [...__touched], mism: mismatches() })`));
  check('a tick shows on its row: aria-selected, tint, aria-checked, fill, tick',
    one.shown.row === 'true' && one.shown.tint && one.shown.checked === 'true' && one.shown.fill && one.shown.tick, JSON.stringify(one.shown));
  check('no other row shows selected', one.others === 0 && one.mism.length === 0, JSON.stringify(one));
  check('the header checkbox shows a partial page', one.header === 'mixed', one.header);
  check('only the ticked row is written to', one.touched.length === 1 && one.touched[0] === k3, JSON.stringify(one.touched));
  await eval_(`__mo.disconnect(); true`);

  // ── two writes in one task: the second one wins on screen ─────────────
  await eval_(`(() => { const s = sel(); const k = rows()[5].dataset.rowKey; s.toggle(k); window.__mid = s.isSelected(k); s.toggle(k); window.__end = s.isSelected(k); return true; })()`);
  await eval_('settled()');
  const twice = JSON.parse(await eval_(`JSON.stringify({ mid: __mid, end: __end, shown: shown(rows()[5]), mism: mismatches() })`));
  check('isSelected() answers synchronously after each write', twice.mid === true && twice.end === false, JSON.stringify(twice));
  check('a row toggled twice in one task ends up showing unselected', twice.shown.checked === 'false' && ! twice.shown.tint && twice.mism.length === 0, JSON.stringify(twice));

  // A read between two writes must not freeze the row on the intermediate value.
  await eval_(`(() => { const s = sel(); const tr = rows()[6]; const k = tr.dataset.rowKey; s.toggle(k); return true; })()`);
  await eval_('settled()');
  await eval_(`(() => { const s = sel(); const k = rows()[6].dataset.rowKey; s.toggle(k); s.toggle(k); return true; })()`);
  await eval_('settled()');
  check('a row read between writes follows the final state', await eval_(`shown(rows()[6]).checked === 'true' && mismatches().length === 0`));
  await eval_(`sel().toggle(rows()[6].dataset.rowKey); true`);
  await eval_('settled()');

  // ── header select-all on page 1 ─────────────────────────────────────────
  await eval_(`header().click()`);
  await waitFor(`selectedOnPage().length === 20`);
  await eval_('settled()');
  check('the header selects the page: every row shows it',
    await eval_(`selectedOnPage().length === 20 && mismatches().length === 0 && header().getAttribute('aria-checked') === 'true'`),
    await eval_(`JSON.stringify({ n: selectedOnPage().length, mism: mismatches(), header: header().getAttribute('aria-checked') })`));
  await shot('01-page-selected');

  // ── page 2: the header and the rows are asked about a page they have not seen ──
  const firstKeyPage1 = await eval_(`rows()[0].dataset.rowKey`);
  await eval_(`$q('[data-testid="table-page-next"]').click()`);
  await waitFor(`rows()[0] && rows()[0].dataset.rowKey !== ${JSON.stringify(firstKeyPage1)}`, { timeout: 15000 });
  await eval_('settled()');
  const p2 = JSON.parse(await eval_(`JSON.stringify({ n: selectedOnPage().length, mism: mismatches(), header: header().getAttribute('aria-checked'), count: sel().selectedCount })`));
  check('page 2 arrives with none of its rows selected and the page-1 selection kept',
    p2.n === 0 && p2.mism.length === 0 && p2.count === 20, JSON.stringify(p2));
  // The header reads the whole selection, not the page: 20 kept from page 1 make it mixed.
  check('the header on page 2 shows mixed (the page-1 selection counts)', p2.header === 'mixed', p2.header);

  await eval_(`box(rows()[2]).click()`);
  await waitFor(`selectedOnPage().length === 1`);
  await eval_('settled()');
  check('a tick on page 2 reaches the header (mixed) and its row',
    await eval_(`header().getAttribute('aria-checked') === 'mixed' && mismatches().length === 0 && sel().selectedCount === 21`),
    await eval_(`JSON.stringify({ header: header().getAttribute('aria-checked'), count: sel().selectedCount, mism: mismatches() })`));

  await eval_(`header().click()`);
  await waitFor(`selectedOnPage().length === 20`);
  await eval_('settled()');
  check('the header completes page 2 and keeps page 1 (40 selected)',
    await eval_(`header().getAttribute('aria-checked') === 'true' && sel().selectedCount === 40 && mismatches().length === 0`));

  // Header again: page 2 is cleared, page 1 stays.
  await eval_(`header().click()`);
  await waitFor(`selectedOnPage().length === 0`);
  await eval_('settled()');
  check('the header clears page 2 only',
    await eval_(`header().getAttribute('aria-checked') === 'mixed' && sel().selectedCount === 20 && mismatches().length === 0`));

  // ── back to page 1: its rows still show selected ─────────────────────────
  await eval_(`$q('[data-testid="table-page-prev"]').click()`);
  await waitFor(`rows()[0] && rows()[0].dataset.rowKey === ${JSON.stringify(firstKeyPage1)}`, { timeout: 15000 });
  await eval_('settled()');
  check('page 1 comes back with all 20 rows showing selected',
    await eval_(`selectedOnPage().length === 20 && mismatches().length === 0 && header().getAttribute('aria-checked') === 'true'`),
    await eval_(`JSON.stringify({ n: selectedOnPage().length, mism: mismatches() })`));

  // ── all-matching mode: `selected` holds the exclusions ────────────────────
  await eval_(`$q('[data-testid="table-select-all-matching"]').click()`);
  await waitFor(`sel().mode === 'all'`, { timeout: 15000 });
  await eval_('settled()');
  check('all-matching mode: every row shows selected (a server-side write)',
    await eval_(`selectedOnPage().length === 20 && mismatches().length === 0 && sel().selectedCount === 40`),
    await eval_(`JSON.stringify({ n: selectedOnPage().length, mism: mismatches(), count: sel().selectedCount })`));

  await eval_(`box(rows()[4]).click()`);
  await waitFor(`selectedOnPage().length === 19`);
  await eval_('settled()');
  check('unticking one row in all mode shows on that row alone (39 selected)',
    await eval_(`shown(rows()[4]).checked === 'false' && ! shown(rows()[4]).tint && mismatches().length === 0 && sel().selectedCount === 39 && header().getAttribute('aria-checked') === 'mixed'`),
    await eval_(`JSON.stringify({ row: shown(rows()[4]), count: sel().selectedCount, mism: mismatches(), header: header().getAttribute('aria-checked') })`));
  await shot('02-all-mode-exclusion');

  // ── deselect everything from the bulk bar ────────────────────────────────
  const deselect = await eval_(`!! $q('[data-testid="table-deselect"]')`);
  if (deselect) {
    await eval_(`$q('[data-testid="table-deselect"]').click()`);
  } else {
    await eval_(`sel().deselectAll(); true`);
  }
  await waitFor(`selectedOnPage().length === 0`);
  await eval_('settled()');
  check('deselect-all clears every row and the header',
    await eval_(`mismatches().length === 0 && sel().selectedCount === 0 && header().getAttribute('aria-checked') === 'false' && sel().mode === 'keys'`),
    await eval_(`JSON.stringify({ count: sel().selectedCount, mode: sel().mode, mism: mismatches() })`));
} catch (error) {
  check('driver ran to completion', false, error.message);
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
