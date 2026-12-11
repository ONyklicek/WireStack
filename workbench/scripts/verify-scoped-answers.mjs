import { openPage, checker } from './lib/cdp.mjs';

/*
 * Answers scoped to what moved, under `Table::rowPartials()`
 * (/previews/table-scoped-answers).
 *
 * A selection tick on a table with totals: the browser commits it because the
 * footer is the one thing the server draws from a selection — the scope toggle
 * grows its "selection" option, and the selection's totals move. The answer is
 * that footer and nothing else; the checkbox, the tint and the bulk bar are the
 * selection controller's. What this drives, tick by tick:
 *
 *   - every commit comes back as the footers alone — no page, no island;
 *   - the toggle grows its option with the first tick and loses it with the
 *     last, and the selection's total is the sum of the rows ticked, through a
 *     page select, "every line the filter matches" and back to the page;
 *   - the bulk bar counts what is selected all along;
 *   - the footer the answers left is the footer a full render of the same
 *     state draws.
 *
 * And an action: a row's button, a row's modal and a bulk action — one with a
 * confirmation that clears the selection — each answer with the rows they
 * acted on, the totals and (for a modal) the modal, and a delete, which moves
 * the page, with the data region as without the flag. The rows and the footer
 * they leave are the ones a full render draws.
 *
 * Usage:
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # in background
 *   node workbench/scripts/verify-scoped-answers.mjs
 */

const url = process.env.PREVIEW_URL ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews/table-scoped-answers`;

// Before the page script runs, so the first message is counted too: every
// Livewire response is summarised, and every message is counted as it finishes
// — finished meaning morphed, not merely fetched.
const preload = `
  window.__lw = { sent: 0, done: 0, responses: [] };
  const originalFetch = window.fetch;
  window.fetch = function (...args) {
    const target = typeof args[0] === 'string' ? args[0] : (args[0]?.url ?? '');
    const promise = originalFetch.apply(this, args);
    if (target.includes('/livewire')) {
      let asked = [];
      let updates = [];
      try {
        const body = JSON.parse(args[1]?.body ?? '{}');
        asked = body.components.flatMap((c) => (c.calls ?? []).map((call) => call.method));
        updates = body.components.flatMap((c) => Object.keys(c.updates ?? {}));
      } catch (e) {}
      promise.then((response) => response.clone().json().then((body) => {
        const components = body?.components ?? [];
        window.__lw.responses.push({
          asked,
          updates,
          hasHtml: components.some((c) => c?.effects?.html !== undefined),
          islands: components.reduce((n, c) => n + (c?.effects?.islandFragments ?? []).length, 0),
          islandNames: components.flatMap((c) => (c?.effects?.islandFragments ?? []).map((f) => (f.match(/name=([^|]+)[|]/) ?? [])[1])),
          names: Object.keys(Object.assign({}, ...components.map((c) => c?.effects?.wirePartials ?? {}))),
          bytes: JSON.stringify(body).length,
        });
      }).catch(() => {})).catch(() => {});
    }
    return promise;
  };
  document.addEventListener('livewire:init', () => {
    Livewire.interceptMessage(({ onFinish }) => {
      window.__lw.sent++;
      onFinish(() => { window.__lw.done++; });
    });
  });
`;

const helpers = `
  window.$root = () => document.querySelector('[data-selection-root]');
  window.$wireTable = () => Livewire.find($root().closest('[wire\\\\:id]').getAttribute('wire:id'));
  window.$summary = () => document.querySelector('tfoot[wire\\\\:partial="summary"]');
  window.$total = () => Number(($summary()?.textContent.match(/Total:\\s*([\\d\\s,.]+)/) ?? [])[1]?.replace(/[^\\d]/g, '') ?? NaN);
  window.$scopes = () => Array.from($summary()?.querySelectorAll('[data-testid^="summary-scope-"]') ?? []).map((b) => b.dataset.testid.replace('summary-scope-', ''));
  window.$bar = () => document.querySelector('[data-testid=table-bulk-bar]');
  window.$barShown = () => !! $bar() && getComputedStyle($bar()).display !== 'none';
  window.$count = () => Number($bar()?.querySelector('[x-text="selectedCount"]')?.textContent ?? NaN);
  window.$tick = (key) => document.querySelector('tbody tr[data-row-key="' + key + '"] [data-testid=table-row-select]').click();
  window.$settled = (n) => window.__lw.done >= n && window.__lw.sent === window.__lw.done;
  // One serialisation for both sides of a comparison: comments and
  // whitespace-only text dropped, whitespace collapsed, attributes in one order.
  window.$norm = (el) => {
    const root = el.cloneNode(true);
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_COMMENT | NodeFilter.SHOW_TEXT);
    const drop = [];
    while (walker.nextNode()) {
      const n = walker.currentNode;
      if (n.nodeType === Node.COMMENT_NODE || n.textContent.trim() === '') drop.push(n);
      else n.textContent = n.textContent.replace(/\\s+/g, ' ').trim();
    }
    drop.forEach((n) => n.remove());
    for (const node of [root, ...root.querySelectorAll('*')]) {
      const attributes = [...node.attributes].map((a) => [a.name, a.value]).sort(([x], [y]) => (x < y ? -1 : x > y ? 1 : 0));
      attributes.forEach(([name]) => node.removeAttribute(name));
      attributes.forEach(([name, value]) => node.setAttribute(name, value));
    }
    return root.outerHTML;
  };
  true;
`;

const { eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url, shotPrefix: 'scoped-answers', width: 1400, height: 1000, settle: 2500, preload,
});

const { check, finish } = checker();

const sent = () => eval_('window.__lw.sent');

// Wait until a message sent after `before` has been answered AND morphed. The
// tick's commit is debounced (350 ms), so the message may not exist yet.
const settle = async (before) => {
  const ok = await waitFor(`window.__lw.sent > ${before} && $settled(${before + 1})`, { timeout: 15000 });
  await eval_('new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(() => r(true))))');
  return ok;
};

const answers = () => eval_('JSON.stringify(window.__lw.responses)').then(JSON.parse);

// Each selection change as the browser sends it: the commit, alone, answered
// with footers and nothing else — the table's always, the cards' only where the
// layout the browser reported draws them (a wide window reports the table, and
// the cards' footer is left for the render that brings the cards back).
let footers = [];
const footerOnly = (r) => r.length > 0 && r.every((x) => ! x.hasHtml && x.islands === 0
  && x.names.includes('summary') && x.names.every((name) => footers.includes(name)));

const pageSum = (from, to) => Array.from({ length: to - from + 1 }, (_, i) => (from + i) * 10).reduce((a, b) => a + b, 0);

try {
  await waitFor(`!! document.querySelector('tbody tr[data-row-key]') && !! window.Alpine && !! window.__lw`, { timeout: 15000 });
  await eval_(helpers);

  footers = JSON.parse(await eval_(`JSON.stringify(Array.from(document.querySelectorAll('[wire\\\\:partial^="summary"]')).map((e) => e.getAttribute('wire:partial')).sort())`));
  check('the page holds the footer anchors', footers.includes('summary'), JSON.stringify(footers));

  const all = await eval_('$total()');
  check('the footer opens on every line the filter matches', all === pageSum(1, 40), String(all));
  check('…with no selection option before anything is selected', JSON.stringify(await eval_('$scopes()')) === '["query","page"]', JSON.stringify(await eval_('$scopes()')));

  // ── The first tick ──────────────────────────────────────────────────
  let before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`$tick('1')`);
  await settle(before);

  let r = await answers();
  check('a tick commits, and the answer is the footers alone', footerOnly(r), JSON.stringify(r));
  check('…the toggle grew its selection option', (await eval_('$scopes()')).includes('selection'), JSON.stringify(await eval_('$scopes()')));
  check('…the bulk bar counts one', (await eval_('$barShown()')) && (await eval_('$count()')) === 1, String(await eval_('$count()')));
  console.log(`  a tick answered in ${r[0]?.bytes} B`);

  // The scope is a call, and renders as it always did.
  before = await sent();
  await eval_(`$summary().querySelector('[data-testid=summary-scope-selection]').click()`);
  await settle(before);
  check('the selection scope totals the ticked line', (await eval_('$total()')) === 10, String(await eval_('$total()')));

  // ── Two more ticks, one commit ──────────────────────────────────────
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`$tick('2'); $tick('3')`);
  await settle(before);

  r = await answers();
  check('two quick ticks commit once, as the footers', r.length === 1 && footerOnly(r), JSON.stringify(r));
  check('…and the total is the three lines', (await eval_('$total()')) === 60, String(await eval_('$total()')));
  check('…the bar counts three', (await eval_('$count()')) === 3, String(await eval_('$count()')));

  // The footer the answers left is the one a full render draws.
  const live = await eval_('$norm($summary())');
  before = await sent();
  await eval_('$wireTable().$refresh()');
  await settle(before);
  const full = await eval_('$norm($summary())');
  check('the footer the ticks left is the footer a full render draws', live === full, firstDifference(live, full));

  await shot('01-three-selected');

  // ── The page, everything, the page again, nothing ───────────────────
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('[data-testid=table-select-all]').click()`);
  await settle(before);
  r = await answers();
  check('selecting the page answers with the footers', footerOnly(r), JSON.stringify(r));
  check('…totalling the page', (await eval_('$total()')) === pageSum(1, 10), String(await eval_('$total()')));
  check('…counting ten', (await eval_('$count()')) === 10, String(await eval_('$count()')));

  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('[data-testid=table-select-all-matching]').click()`);
  await settle(before);
  r = await answers();
  check('every matching line answers with the footers', footerOnly(r), JSON.stringify(r));
  check('…totalling all forty', (await eval_('$total()')) === pageSum(1, 40), String(await eval_('$total()')));
  check('…counting forty', (await eval_('$count()')) === 40, String(await eval_('$count()')));

  // One line out of everything: the exclusion list, in the same answer shape.
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`$tick('4')`);
  await settle(before);
  r = await answers();
  check('unticking one line of everything answers with the footers', footerOnly(r), JSON.stringify(r));
  check('…totalling the rest', (await eval_('$total()')) === pageSum(1, 40) - 40, String(await eval_('$total()')));
  check('…counting thirty-nine', (await eval_('$count()')) === 39, String(await eval_('$count()')));

  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('[data-testid=table-select-only-page]').click()`);
  await settle(before);
  r = await answers();
  check('back to the page answers with the footers', footerOnly(r), JSON.stringify(r));
  check('…totalling the page', (await eval_('$total()')) === pageSum(1, 10), String(await eval_('$total()')));

  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('[data-testid=table-deselect]').click()`);
  await settle(before);
  r = await answers();
  check('deselecting answers with the footers', footerOnly(r), JSON.stringify(r));
  check('…the bulk bar left', ! (await eval_('$barShown()')));
  check('…the toggle lost its selection option', ! (await eval_('$scopes()')).includes('selection'), JSON.stringify(await eval_('$scopes()')));
  check('…and the footer is back on every line', (await eval_('$total()')) === pageSum(1, 40), String(await eval_('$total()')));

  const liveEnd = await eval_('$norm($summary())');
  before = await sent();
  await eval_('$wireTable().$refresh()');
  await settle(before);
  check('…which is the footer a full render draws', liveEnd === (await eval_('$norm($summary())')), firstDifference(liveEnd, await eval_('$norm($summary())')));

  // ── A search with a tick pending ────────────────────────────────────
  // The tick's commit and the search ride one request; the footer does not
  // cover a search, so the page renders.
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`$tick('5'); $wireTable().$set('tableState.search', 'Line 05')`);
  await waitFor(`window.__lw.responses.some((x) => x.updates.includes('tableState.search'))`, { timeout: 15000 });
  await waitFor(`window.__lw.sent === window.__lw.done`, { timeout: 15000 });
  r = await answers();
  const search = r.find((x) => x.updates.includes('tableState.search'));
  check('a search riding with a tick renders the page', search?.hasHtml === true, JSON.stringify(r));
  check('…which shows the one line', JSON.stringify(await eval_(`Array.from(document.querySelectorAll('tbody tr[data-row-key]')).map((t) => t.dataset.rowKey)`)) === '["5"]',
    JSON.stringify(await eval_(`Array.from(document.querySelectorAll('tbody tr[data-row-key]')).map((t) => t.dataset.rowKey)`)));

  // ── Actions: the rows they acted on ─────────────────────────────────
  // A clean slate: no search, nothing selected, the totals over every line.
  before = await sent();
  await eval_(`$wireTable().$set('tableState.search', '')`);
  await settle(before);
  before = await sent();
  await eval_(`document.querySelector('[data-testid=table-deselect]').click()`);
  await settle(before);
  before = await sent();
  await eval_(`$summary().querySelector('[data-testid=summary-scope-query]').click()`);
  await settle(before);
  await waitFor(`document.querySelectorAll('tbody tr[data-row-key]').length === 10`, { timeout: 15000 });

  const amountOf = (key) => eval_(`Number(document.querySelector('tbody tr[data-row-key="${key}"]')?.children[3]?.textContent.trim())`);
  const actionAnswer = (r, rows, islands = []) => r.length === 1 && ! r[0].hasHtml
    && JSON.stringify(r[0].names.filter((n) => n.startsWith('row-')).sort()) === JSON.stringify(rows)
    && r[0].names.includes('summary')
    && JSON.stringify(r[0].islandNames) === JSON.stringify(islands);
  const totalBefore = await eval_('$total()');

  // A row action.
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('tbody tr[data-row-key="2"] [data-testid=action-bump]').click()`);
  await settle(before);
  r = await answers();
  check('a row action answers with its row and the totals', actionAnswer(r, ['row-2']), JSON.stringify(r));
  check('…the row shows the new amount', (await amountOf('2')) === 30, String(await amountOf('2')));
  check('…and the footer the new total', (await eval_('$total()')) === totalBefore + 10, String(await eval_('$total()')));
  console.log(`  a row action answered in ${r[0]?.bytes} B`);

  // A row's modal: opened as its own island, submitted as the row and the modal.
  before = await sent();
  await eval_(`document.querySelector('tbody tr[data-row-key="3"] [data-testid=action-rename]').click()`);
  await settle(before);
  await waitFor(`!! document.querySelector('[data-testid=modal-submit]') && document.querySelector('[data-testid=modal-submit]').offsetParent !== null`, { timeout: 15000 });
  await eval_(`(() => { const i = Array.from(document.querySelectorAll('input')).find((el) => (el.getAttribute('wire:model') ?? '').endsWith('data.name')); i.value = 'Renamed three'; i.dispatchEvent(new Event('input', { bubbles: true })); return true; })()`);
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('[data-testid=modal-submit]').click()`);
  await settle(before);
  r = await answers();
  check('a modal submit answers with its row, the totals and the modal', actionAnswer(r, ['row-3'], ['action-modals']), JSON.stringify(r));
  check('…the row shows the new name', await eval_(`document.querySelector('tbody tr[data-row-key="3"]').textContent.includes('Renamed three')`));
  await waitFor(`! document.querySelector('[data-testid=modal-submit]') || document.querySelector('[data-testid=modal-submit]').offsetParent === null`, { timeout: 15000 });
  check('…and the modal closed', true);
  console.log(`  a modal submit answered in ${r[0]?.bytes} B`);

  // A bulk action over two ticked rows.
  before = await sent();
  await eval_(`$tick('4'); $tick('5')`);
  await settle(before);
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('[data-testid=bulk-action-approve]').click()`);
  await settle(before);
  r = await answers();
  check('a bulk action answers with the selected rows and the totals', actionAnswer(r, ['row-4', 'row-5']), JSON.stringify(r));
  console.log(`  a bulk action answered in ${r[0]?.bytes} B`);

  check('…which it cleared, as a bulk action does by default', ! (await eval_('$barShown()')));

  // A confirmed bulk action, over the same two rows ticked again.
  before = await sent();
  await eval_(`$tick('4'); $tick('5')`);
  await settle(before);
  before = await sent();
  await eval_(`document.querySelector('[data-testid=bulk-action-pay]').click()`);
  await settle(before);
  await waitFor(`!! document.querySelector('[data-testid=confirmation-confirm]') && document.querySelector('[data-testid=confirmation-confirm]').offsetParent !== null`, { timeout: 15000 });
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('[data-testid=confirmation-confirm]').click()`);
  await settle(before);
  r = await answers();
  check('a confirmed bulk action answers with the rows, the totals and the modal', actionAnswer(r, ['row-4', 'row-5'], ['action-modals']), JSON.stringify(r));
  check('…the selection it cleared took the bulk bar away', ! (await eval_('$barShown()')));
  check('…and the rows show the new amounts', (await amountOf('4')) === 41 && (await amountOf('5')) === 51, `${await amountOf('4')} ${await amountOf('5')}`);

  // A delete moves the page: the region is the answer, as without the flag.
  before = await sent();
  await eval_('window.__lw.responses = []');
  await eval_(`document.querySelector('tbody tr[data-row-key="6"] [data-testid=action-remove]').click()`);
  await settle(before);
  r = await answers();
  check('a delete answers with the data region', r.length === 1 && (r[0].hasHtml || r[0].islands > 0) && ! r[0].names.length, JSON.stringify(r));
  check('…the row left and the next one came up', JSON.stringify(await eval_(`Array.from(document.querySelectorAll('tbody tr[data-row-key]')).map((t) => t.dataset.rowKey)`)) === '["1","2","3","4","5","7","8","9","10","11"]',
    JSON.stringify(await eval_(`Array.from(document.querySelectorAll('tbody tr[data-row-key]')).map((t) => t.dataset.rowKey)`)));

  // Everything the actions left is what a full render draws.
  const rowsAndFooter = `$norm(document.querySelector('tbody')) + $norm($summary())`;
  const liveTable = await eval_(rowsAndFooter);
  before = await sent();
  await eval_('$wireTable().$refresh()');
  await settle(before);
  const fullTable = await eval_(rowsAndFooter);
  check('the rows and the footer the actions left are what a full render draws', liveTable === fullTable, firstDifference(liveTable, fullTable));
  await shot('02-after-actions');
} catch (err) {
  check('driver ran to completion', false, err?.stack ?? String(err));
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}

/** Where two serialisations part, with a little context either side. */
function firstDifference(a = '', b = '') {
  if (a === b) return '';
  let i = 0;
  while (i < a.length && a[i] === b[i]) i++;
  return `at ${i}: «${a.slice(Math.max(0, i - 80), i + 120)}» vs «${b.slice(Math.max(0, i - 80), i + 120)}»`;
}
