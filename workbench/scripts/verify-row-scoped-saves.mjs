import { execFileSync } from 'node:child_process';
import { openPage, checker } from './lib/cdp.mjs';

/*
 * Row-scoped cell saves under `Table::rowPartials()`
 * (/previews/table-row-scoped-saves).
 *
 * Every editable cell sits inside the data-region island and aims its writes
 * there. With row partials on, the server answers such a write with the row and
 * the footer total and declines the island itself, so the answer no longer
 * depends on the cell knowing to leave the island off. What this drives, for a
 * text, a number, a select, a toggle and a checkbox cell:
 *
 *   - the write is aimed at the island and comes back with no island, no page
 *     and no other row — only `row-{key}` and `summary`;
 *   - the row it sends is the row a fresh page renders for the same state, node
 *     for node, and so is the footer; after a reload the live rows and footer are
 *     equal to the ones the partials left, apart from what Alpine changed at
 *     runtime on the cells that were used;
 *   - a refused value shows its error in the cell and sends nothing;
 *   - five rows saved back to back each come back as their own row;
 *   - sorted by the edited column, a write that would move the row leaves it
 *     where it stands, drawn for that place — its stripe and the position the
 *     next write sends — the total moves, and the next full render puts it in
 *     place.
 *
 * Values are stamped per run, so a leftover from the last run cannot pass for a
 * fresh write.
 *
 * Usage:
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # in background
 *   node workbench/scripts/verify-row-scoped-saves.mjs
 */

const url = process.env.PREVIEW_URL ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews/table-row-scoped-saves`;
const db = process.env.PREVIEW_DB ?? 'vendor/orchestra/testbench-core/laravel/database/database.sqlite';
const sql = (query) => execFileSync('sqlite3', ['-cmd', '.timeout 5000', db, query], { encoding: 'utf8' }).trim();

// Before the page script runs, so the first message is counted too: every
// Livewire response is summarised (what was asked, what came back), and every
// message is counted as it finishes — finished meaning morphed, not merely
// fetched, which is what a driver has to wait on.
const preload = `
  window.__lw = { sent: 0, done: 0, responses: [] };
  const originalFetch = window.fetch;
  window.fetch = function (...args) {
    const target = typeof args[0] === 'string' ? args[0] : (args[0]?.url ?? '');
    const promise = originalFetch.apply(this, args);
    if (target.includes('/livewire')) {
      let asked = [];
      try {
        asked = JSON.parse(args[1]?.body ?? '{}').components.flatMap((c) => (c.calls ?? []).map((call) => ({
          method: call.method, params: call.params, island: call.metadata?.island?.name ?? null,
        })));
      } catch (e) {}
      promise.then((response) => response.clone().json().then((body) => {
        const components = body?.components ?? [];
        const partials = Object.assign({}, ...components.map((c) => c?.effects?.wirePartials ?? {}));
        window.__lw.responses.push({
          asked,
          hasHtml: components.some((c) => c?.effects?.html !== undefined),
          islands: components.reduce((n, c) => n + (c?.effects?.islandFragments ?? []).length, 0),
          partials,
          returns: components.flatMap((c) => c?.effects?.returns ?? []),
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

// Page helpers, installed again after every reload.
const helpers = `
  window.$row = (key) => document.querySelector('tbody tr[data-row-key="' + key + '"]');
  window.$keys = () => Array.from(document.querySelectorAll('tbody tr[data-row-key]')).map((r) => r.dataset.rowKey);
  window.$cell = (key, column) => window.$row(key)?.querySelector('[data-record-key="' + key + '"][data-column-name="' + column + '"]');
  window.$summary = () => document.querySelector('tfoot[wire\\\\:partial="summary"]');
  window.$total = () => Number((window.$summary()?.textContent.match(/Total:\\s*([\\d\\s,.]+)/) ?? [])[1]?.replace(/[^\\d]/g, '') ?? NaN);

  // One serialisation for both sides of every comparison: parsed the same way,
  // comments and whitespace-only text dropped, runs of whitespace collapsed,
  // attributes in one order (a morph adds the ones it brings at the end).
  // 'live' also drops what Alpine owns at runtime on a cell that was used —
  // x-ignore and x-cloak are removed as it starts, style is x-show's, an
  // attribute bound with ':name' is the binding's (the saved flash on a class,
  // a checkbox's checked), a text input's saving and saved state is set from
  // the cell's script (readonly, aria-busy, the '!'-classes of the flash), the
  // spinner and error it puts in its decor slot as it starts are its own, and
  // the cell root keeps the x-data it started from on purpose (its sync node
  // carries the server's latest word, and is compared).
  window.$norm = (html, live) => {
    const t = document.createElement('template');
    t.innerHTML = html.trim().startsWith('<tr') ? '<table><tbody>' + html + '</tbody></table>' : '<table>' + html + '</table>';
    const root = t.content.querySelector('[wire\\\\:partial]');
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_COMMENT | NodeFilter.SHOW_TEXT);
    const drop = [];
    while (walker.nextNode()) {
      const n = walker.currentNode;
      if (n.nodeType === Node.COMMENT_NODE || n.textContent.trim() === '') drop.push(n);
      else n.textContent = n.textContent.replace(/\\s+/g, ' ').trim();
    }
    drop.forEach((n) => n.remove());
    for (const el of [root, ...root.querySelectorAll('*')]) {
      // A lean row's seal is per mount by design: the fresh page is another
      // mount and draws its own. Only its presence is compared.
      if (el.hasAttribute('data-wire-seal')) el.setAttribute('data-wire-seal', 'seal');
      if (el.hasAttribute('class')) el.setAttribute('class', el.getAttribute('class').trim().split(/\\s+/).join(' '));
      if (live) {
        ['x-ignore', 'x-cloak', 'style'].forEach((a) => el.removeAttribute(a));
        if (el.hasAttribute('data-cell-deferred')) el.removeAttribute('x-data');
        if (el.hasAttribute('data-cell-decor')) el.replaceChildren();
        if (el.hasAttribute('data-cell-input')) {
          ['readonly', 'aria-busy'].forEach((a) => el.removeAttribute(a));
          el.setAttribute('class', el.getAttribute('class').split(' ').filter((c) => ! /(^|:)!/.test(c)).join(' '));
        }
        for (const a of [...el.attributes]) {
          if (a.name.startsWith(':') || a.name.startsWith('x-bind:')) el.removeAttribute(a.name.replace(/^(:|x-bind:)/, ''));
        }
      }
      const attributes = [...el.attributes].map((a) => [a.name, a.value]).sort(([x], [y]) => (x < y ? -1 : x > y ? 1 : 0));
      attributes.forEach(([name]) => el.removeAttribute(name));
      attributes.forEach(([name, value]) => el.setAttribute(name, value));
    }
    return root.outerHTML;
  };

  // What a row's place decides: whether it is striped and the position it is
  // drawn for — per row, in order — and the grid keeps exactly one tab stop.
  // The rows that break it are what a failure reports.
  window.$places = () => Array.from(document.querySelectorAll('tbody tr[data-row-key]')).map((r, i) => ({
    key: r.dataset.rowKey, at: i, drawnAt: Number(r.dataset.rowIndex),
    // A closed line is drawn inactive, which takes the place of the stripe.
    striped: r.className.split(/\\s+/).includes('bg-gray-50/50'), inactive: /line-through/.test(r.className),
    tabindex: r.getAttribute('tabindex'),
  }));
  window.$placesOff = () => window.$places().filter((p) => p.drawnAt !== p.at || (! p.inactive && p.striped !== (p.at % 2 === 1)));
  window.$placesHold = () => window.$placesOff().length === 0
    && window.$places().filter((p) => p.tabindex === '0').length === 1;

  window.$settled = (n) => window.__lw.done >= n && window.__lw.sent === window.__lw.done;
  true;
`;

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url, shotPrefix: 'row-scoped-saves', width: 1500, height: 1000, settle: 3000, preload,
});

const { check, finish } = checker();

const ready = () => waitFor(`!! document.querySelector('tbody tr[data-row-key]') && !! window.Alpine && !! window.__lw`, { timeout: 15000 });

// Page.reload answers before the new document replaces the old one, so a ready()
// right after it can pass on the page being left — and the next probe then lands
// in the new document while it is still parsing. Mark the old page and wait for a
// ready page without the mark.
const reload = async () => {
  await eval_('window.__beforeReload = true');
  await page('Page.reload');
  await waitFor(`! window.__beforeReload && !! document.querySelector('tbody tr[data-row-key]') && !! window.Alpine && !! window.__lw`, { timeout: 15000 });
};

// Type into a text cell the way a person does — focus, replace, Enter — through
// real input events, so the deferred cell wakes on its own.
const typeInto = async (key, column, value) => {
  await eval_(`(() => { const i = $cell(${JSON.stringify(key)}, ${JSON.stringify(column)}).querySelector('input'); i.scrollIntoView({ block: 'center' }); i.focus(); i.select(); return true; })()`);
  await page('Input.insertText', { text: value });
  await page('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13, text: '\r' });
  await page('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });
};

const sent = () => eval_('window.__lw.sent');

// Wait until `count` more messages than `before` have been answered AND morphed.
const settle = async (before, count = 1) => {
  const ok = await waitFor(`$settled(${before + count})`, { timeout: 15000 });
  await eval_('new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(() => r(true))))');
  return ok;
};

const stamp = String(Date.now()).slice(-5);

try {
  await ready();
  await eval_(helpers);

  check('every row of the page is anchored', (await eval_(`$keys().length`)) === 40, String(await eval_(`$keys().length`)));

  const totalAtStart = await eval_('$total()');
  check('the footer total reads as a number', Number.isFinite(totalAtStart), String(totalAtStart));

  // ── One write per cell type ─────────────────────────────────────────
  // Line 5 is open, so its select closing it also turns the row inactive and
  // takes its Hold action away: the row partial carries the row's state and its
  // actions, not only the cell.
  const edits = [
    { type: 'text', key: '6', column: 'name', value: `Text ${stamp}` },
    { type: 'number', key: '8', column: 'amount', value: '1080' },
    { type: 'select', key: '5', column: 'status', value: 'closed' },
    { type: 'toggle', key: '7', column: 'approved' },
    { type: 'checkbox', key: '9', column: 'paid' },
  ];

  const answered = {};

  for (const edit of edits) {
    const before = await sent();
    await eval_('window.__lw.responses = []');

    if (edit.type === 'text' || edit.type === 'number') {
      await typeInto(edit.key, edit.column, edit.value);
    } else if (edit.type === 'select') {
      await eval_(`$cell('${edit.key}', 'status').querySelector('[aria-haspopup=listbox]').click()`);
      const panel = `[...document.body.children].find((el) => el.querySelector?.('[role=listbox]') && [...el.querySelectorAll('[x-ref=panel]')].some((p) => p.style.display !== 'none'))`;
      await waitFor(`!! (${panel})?.querySelector('[data-testid=select-option-${edit.value}]')`, { timeout: 5000 });
      await eval_(`(${panel}).querySelector('[data-testid=select-option-${edit.value}]').click()`);
    } else if (edit.type === 'toggle') {
      await eval_(`$cell('${edit.key}', '${edit.column}').querySelector('button[role=switch]').click()`);
    } else {
      await eval_(`$cell('${edit.key}', '${edit.column}').querySelector('input[type=checkbox]').click()`);
    }

    await settle(before);

    const r = JSON.parse(await eval_(`JSON.stringify(window.__lw.responses.map((x) => ({
      asked: x.asked, hasHtml: x.hasHtml, islands: x.islands, names: Object.keys(x.partials),
      otherRows: Object.values(x.partials).join('').match(/data-row-key="(\\d+)"/g) ?? [],
      row: x.partials['row-${edit.key}'] ?? null, summary: x.partials['summary'] ?? null, returns: x.returns, bytes: x.bytes,
    })))`));

    const write = r.find((x) => x.asked.some((a) => a.method === 'updateTableCell'));
    answered[edit.key] = write;

    check(`${edit.type}: the write was aimed at the data region`,
      write?.asked.every((a) => a.method !== 'updateTableCell' || a.island === 'data-region'), JSON.stringify(write?.asked));
    check(`${edit.type}: …and landed`, write?.returns?.[0]?.success === true, JSON.stringify(write?.returns));
    check(`${edit.type}: …and came back without the region or the page`,
      write?.hasHtml === false && write?.islands === 0, JSON.stringify({ hasHtml: write?.hasHtml, islands: write?.islands }));
    check(`${edit.type}: …with its row and the total, nothing else`,
      JSON.stringify([...(write?.names ?? [])].sort()) === JSON.stringify([`row-${edit.key}`, 'summary']), JSON.stringify(write?.names));
    check(`${edit.type}: …and no other row in the markup`,
      (write?.otherRows ?? []).every((m) => m === `data-row-key="${edit.key}"`), JSON.stringify(write?.otherRows));
    console.log(`  ${edit.type}: ${write?.bytes} B answer`);
  }

  check('the number write moved the total by exactly its difference',
    (await eval_('$total()')) === totalAtStart + 1000, `${totalAtStart} -> ${await eval_('$total()')}`);
  check('the closed line is drawn inactive', /line-through/.test(await eval_(`$row('5').className`)), await eval_(`$row('5').className`));
  check('…and its Hold action went with it', ! (await eval_(`$row('5').textContent.includes('Hold')`)));

  await shot('01-after-writes');

  // ── The same rows from a fresh render of the same state ──────────────
  const fresh = JSON.parse(await eval_(`(async () => {
    const html = await (await fetch(location.href)).text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const out = {};
    for (const key of ${JSON.stringify(edits.map((e) => e.key))}) {
      out[key] = doc.querySelector('tbody tr[data-row-key="' + key + '"]').outerHTML;
    }
    out.summary = doc.querySelector('tfoot[wire\\\\:partial="summary"]').outerHTML;
    return JSON.stringify(out);
  })()`));

  const live = {};
  for (const edit of edits) {
    const sentRow = await eval_(`$norm(${JSON.stringify(answered[edit.key]?.row ?? '<tr wire:partial="none"></tr>')}, false)`);
    const freshRow = await eval_(`$norm(${JSON.stringify(fresh[edit.key])}, false)`);
    check(`${edit.type}: the row it sent is the row a fresh page renders`, sentRow === freshRow, firstDifference(sentRow, freshRow));
    live[edit.key] = await eval_(`$norm($row('${edit.key}').outerHTML, true)`);
  }

  const lastSummary = answered[edits.at(-1).key]?.summary ?? '';
  check('the total it sent is the footer a fresh page renders',
    (await eval_(`$norm(${JSON.stringify(lastSummary)}, false)`)) === (await eval_(`$norm(${JSON.stringify(fresh.summary)}, false)`)),
    firstDifference(await eval_(`$norm(${JSON.stringify(lastSummary)}, false)`), await eval_(`$norm(${JSON.stringify(fresh.summary)}, false)`)));
  const liveSummary = await eval_(`$norm($summary().outerHTML, true)`);

  // …and the page after a reload, against the page the partials left.
  await reload();
  await eval_(helpers);

  for (const edit of edits) {
    const reloaded = await eval_(`$norm($row('${edit.key}').outerHTML, true)`);
    check(`${edit.type}: after a reload the row is the one the partial left`, reloaded === live[edit.key], firstDifference(live[edit.key], reloaded));
  }
  const reloadedSummary = await eval_(`$norm($summary().outerHTML, true)`);
  check('…and so is the footer', reloadedSummary === liveSummary, firstDifference(liveSummary, reloadedSummary));

  // ── A refused value ────────────────────────────────────────────────
  {
    const before = await sent();
    await eval_('window.__lw.responses = []');
    await typeInto('10', 'name', 'Far too long for the rule');
    await settle(before);
    await waitFor(`!! $cell('10', 'name').querySelector('[data-cell-error]')?.textContent.trim()`, { timeout: 5000 });

    const refused = JSON.parse(await eval_(`JSON.stringify({
      r: window.__lw.responses.map((x) => ({ hasHtml: x.hasHtml, islands: x.islands, names: Object.keys(x.partials), returns: x.returns })),
      error: $cell('10', 'name').querySelector('[data-cell-error]')?.textContent.trim() ?? '',
      shown: getComputedStyle($cell('10', 'name').querySelector('[data-cell-error]')).display !== 'none',
      inCell: $cell('10', 'name').contains($cell('10', 'name').querySelector('[data-cell-error]')),
    })`));

    check('a refused value is refused', refused.r[0]?.returns?.[0]?.success === false, JSON.stringify(refused.r));
    check('…sends nothing back to render', refused.r.every((x) => ! x.hasHtml && x.islands === 0 && x.names.length === 0), JSON.stringify(refused.r));
    check('…and shows its error in the cell', refused.shown && refused.inCell && refused.error.length > 0, JSON.stringify(refused));
    check('…and nothing was written', sql('select name from grid_lines where id = 10') === 'Line 10', sql('select name from grid_lines where id = 10'));
    await shot('02-refused');
  }

  // ── Five rows back to back ─────────────────────────────────────────
  {
    const keys = ['11', '12', '13', '14', '15'];
    const before = await sent();
    await eval_('window.__lw.responses = []');

    for (const key of keys) {
      await typeInto(key, 'name', `Q${key}-${stamp}`);
    }

    await waitFor(`window.__lw.responses.filter((x) => x.asked.some((a) => a.method === 'updateTableCell')).flatMap((x) => x.asked.filter((a) => a.method === 'updateTableCell')).length >= 5`, { timeout: 15000 });
    await waitFor(`window.__lw.sent === window.__lw.done`, { timeout: 15000 });
    await eval_('new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(() => r(true))))');

    const burst = JSON.parse(await eval_(`JSON.stringify({
      r: window.__lw.responses.map((x) => ({ hasHtml: x.hasHtml, islands: x.islands, names: Object.keys(x.partials) })),
      synced: ${JSON.stringify(keys)}.map((k) => $cell(k, 'name').querySelector('[data-server-value]')?.getAttribute('data-server-value')),
      shown: ${JSON.stringify(keys)}.map((k) => $cell(k, 'name').querySelector('input').value),
    })`));

    check('five quick saves never brought back the region or the page',
      burst.r.every((x) => ! x.hasHtml && x.islands === 0), JSON.stringify(burst.r));
    check('…each row came back as itself',
      keys.every((k) => burst.r.some((x) => x.names.includes(`row-${k}`))), JSON.stringify(burst.r.map((x) => x.names)));
    check('…and each row shows what the server now holds',
      keys.every((k, i) => burst.synced[i] === `Q${k}-${stamp}` && burst.shown[i] === `Q${k}-${stamp}`), JSON.stringify(burst));
    check('…which is what was written',
      keys.every((k) => sql(`select name from grid_lines where id = ${k}`) === `Q${k}-${stamp}`),
      keys.map((k) => sql(`select name from grid_lines where id = ${k}`)).join(', '));
    console.log(`  five saves went out as ${burst.r.length} request(s), ${await sent() - before} message(s)`);
  }

  // ── Sorted by the column being edited ──────────────────────────────
  {
    const header = `document.querySelector('[data-testid="table-sort-amount"]')`;
    let before = await sent();
    await eval_(`${header}.click()`);
    await settle(before);

    const sorted = await eval_('$keys()');
    const first = sorted[0];
    const totalBefore = await eval_('$total()');
    const amountBefore = Number(sql(`select amount from grid_lines where id = ${first}`));
    check('sorted ascending by amount, the smallest amount leads', first === '1', JSON.stringify(sorted.slice(0, 5)));
    check('…every row drawn for its place, one tab stop on the grid', await eval_('$placesHold()'), await eval_('JSON.stringify($placesOff())'));

    before = await sent();
    await eval_('window.__lw.responses = []');
    await typeInto(first, 'amount', '9000');
    await settle(before);

    const after = JSON.parse(await eval_(`JSON.stringify({
      keys: $keys(),
      r: window.__lw.responses.map((x) => ({ hasHtml: x.hasHtml, islands: x.islands, names: Object.keys(x.partials) })),
      asked: window.__lw.responses.flatMap((x) => x.asked).filter((a) => a.method === 'updateTableCell'),
      placesHold: $placesHold(),
      places: $placesOff(),
      total: $total(),
      synced: $cell('${first}', 'amount').querySelector('[data-server-value]')?.getAttribute('data-server-value'),
    })`));

    check('a write that would move the row came back as the row',
      after.r.every((x) => ! x.hasHtml && x.islands === 0) && after.r.some((x) => x.names.includes(`row-${first}`)), JSON.stringify(after.r));
    check('…which stays where it stood', JSON.stringify(after.keys) === JSON.stringify(sorted), JSON.stringify(after.keys.slice(0, 5)));
    check('…the write said where the row is drawn', after.asked.length > 0 && after.asked.every((a) => a.params[4] === 0), JSON.stringify(after.asked));
    check('…and the row is drawn for that place: unstriped, one tab stop on the grid', after.placesHold, JSON.stringify(after.places));
    check('…showing its new amount', after.synced === '9000', String(after.synced));
    check('…while the total moved', after.total === totalBefore - amountBefore + 9000, `${totalBefore} -> ${after.total}`);

    // The next full render — here the same header again, descending — sorts it.
    before = await sent();
    await eval_(`${header}.click()`);
    await settle(before);
    check('the next full render puts the row where the sort says', (await eval_('$keys()[0]')) === first, JSON.stringify((await eval_('$keys()')).slice(0, 5)));
    await shot('03-sorted');
  }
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
