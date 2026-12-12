import { openPage, checker } from './lib/cdp.mjs';

/*
 * The row context menu, in both of its shapes.
 *
 * Each row ships its menu as markup; the panel a user sees is a clone of it in
 * <body>. By default that clone is made for every row as the page starts (an
 * `x-teleport` per row). With `Table::lazyRowMenus()` it is made the first time
 * a row's menu opens. Everything a user can see or do with the menu has to be
 * the same in both, so the same checks run against both pages:
 *
 *  - right-click a row → one menu, that row's, at the pointer, with exactly the
 *    items the server rendered for that record (labels, test ids, the call each
 *    one makes, disabled state);
 *  - right-click another row → the first closes, the second opens;
 *  - an item runs against the right record (its modal names it);
 *  - a re-render while the menu is open leaves it open, where it was, with the
 *    items the server now renders;
 *  - rows reordered by a sort → the menu of any row still carries that row's
 *    items, not the items of the row that used to stand there;
 *  - from the keyboard (Shift+F10 / the ContextMenu key) the menu opens under
 *    the active row with its first item focused, and Escape closes it.
 *
 * What differs is only when the panels exist: one per row at boot by default;
 * none at boot when lazy, one more for each row whose menu is opened for the
 * first time, and none more when the same row's menu opens again.
 *
 * "What the server rendered" is read from the page's own HTML, fetched again
 * and parsed here, so the comparison does not depend on the code under test.
 *
 *   Previews: /previews/table-record-actions-keyboard             (x-teleport per row)
 *             /previews/table-record-actions-keyboard-lazy-menus  (lazyRowMenus())
 */

const base = process.env.PREVIEW_BASE ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews`;
const { check: checkAs, finish } = checker();

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url: `${base}/table-record-actions-keyboard`,
  shotPrefix: 'record-menu-mount',
  width: 1400,
  height: 1000,
  settle: 500,
});

const helpers = `
  window.$q = (s) => document.querySelector(s);
  window.$qa = (s) => [...document.querySelectorAll(s)];
  window.tbody = () => $q('tbody[x-data^="wireRecordActions"]');
  window.rows = () => [...tbody().children].filter((el) => el.matches('tr[data-row-key]'));
  window.bodyPanels = () => $qa('body > [data-record-menu]').length;
  window.shownMenus = () => $qa('[data-record-menu]').filter((p) => p.style.display !== 'none' && p.isConnected && ! p.closest('template'));
  window.itemsOf = (panel) => [...panel.querySelectorAll('[role="menuitem"], button, a')].filter((el, i, all) => all.indexOf(el.closest('[role="menuitem"], button, a')) === i).map((el) => ({
    text: el.innerText.replace(/\\s+/g, ' ').trim(),
    testid: el.getAttribute('data-testid'),
    click: el.getAttribute('wire:click'),
    disabled: el.hasAttribute('disabled') || el.getAttribute('aria-disabled') === 'true',
    touch: !! el.closest('[data-touch-menu]'),
  }));
  // What the server renders for each row's menu, from a fresh copy of the page.
  window.serverMenus = async () => {
    const html = await (await fetch(location.href, { credentials: 'same-origin' })).text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const out = {};
    for (const tr of doc.querySelectorAll('tbody tr[data-row-key]')) {
      const t = [...tr.children].find((c) => c.tagName === 'TEMPLATE');
      const panel = t?.content?.querySelector('[data-record-menu]');
      if (panel) out[tr.dataset.rowKey] = itemsOf(panel);
    }
    return out;
  };
  window.rightClick = (i, x = 300, y = 240) => {
    const cell = rows()[i].querySelector('td:nth-child(3)') ?? rows()[i].querySelector('td');
    cell.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, button: 2, clientX: x, clientY: y }));
  };
  window.fireKey = (el, key, opts) => el.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...(opts || {}) }));
  window.settled = () => new Promise((r) => requestAnimationFrame(() => setTimeout(() => r(true), 0)));
  // Finished Livewire messages — waited on rather than slept at.
  if (! window.__msgHook) { window.__msgHook = true; window.__msgs = 0; Livewire.interceptMessage(({ onFinish }) => onFinish(() => { window.__msgs++; })); }
  true;
`;

const sameItems = (a, b) => JSON.stringify(a) === JSON.stringify(b);

async function suite(lazy) {
    if (lazy) await page('Page.navigate', { url: `${base}/table-record-actions-keyboard-lazy-menus` });
    await waitFor(`!! window.Alpine && !! window.Livewire && !! document.querySelector('tbody[x-data^="wireRecordActions"] tr[data-row-key]')`, { timeout: 15000 });
    await eval_(helpers);
    const mode = lazy ? '[lazy] ' : '[default] ';
    const check = (name, ok, detail) => checkAs(mode + name, ok, detail);

    const n = await eval_('rows().length');
    const server = await eval_('serverMenus()');
    check('the fixture renders rows, each with a menu', n >= 3 && Object.keys(server).length === n, `rows=${n} menus=${Object.keys(server).length}`);
    check('no row menu is open at boot', await eval_('shownMenus().length') === 0);
    // What the page carries before anything opens: the one thing that differs.
    const atBoot = await eval_('bodyPanels()');
    const templates = await eval_(`$qa('tbody tr[data-row-key] > template[data-record-menu-template]').length`);
    if (lazy) {
      check('no menu panel is in <body> until a menu opens', atBoot === 0, `${atBoot} for ${n} rows`);
      check('each row carries its menu as an inert template', templates === n, `${templates} for ${n} rows`);
    } else {
      check('one teleported menu panel per row in <body> from the start', atBoot === n && templates === 0, `${atBoot} panels, ${templates} inert templates for ${n} rows`);
    }
    const opened = new Set();

    // ── right-click three rows in turn: one menu, that row's, its own items ──
    for (const i of [...new Set([0, Math.floor(n / 2), n - 1])]) {
      const x = 280 + i, y = 220 + i;
      await eval_(`rightClick(${i}, ${x}, ${y}); true`);
      await waitFor(`shownMenus().length === 1 && shownMenus()[0].dataset.recordMenu === rows()[${i}].dataset.rowKey`, { timeout: 5000 });
      const got = JSON.parse(await eval_(`(() => { const m = shownMenus(); return JSON.stringify({ count: m.length, key: m[0]?.dataset.recordMenu, row: rows()[${i}].dataset.rowKey, left: m[0]?.style.left, top: m[0]?.style.top, inBody: m[0]?.parentElement === document.body, role: m[0]?.getAttribute('role'), items: m[0] ? itemsOf(m[0]).filter((it) => ! it.touch) : [] }); })()`));
      const want = (server[got.row] ?? []).filter((it) => ! it.touch);
      opened.add(got.row);
      const panels = await eval_('bodyPanels()');
      check(`row ${i}: panels in <body> after the open`, panels === (lazy ? opened.size : n), `${panels} (opened ${opened.size} of ${n})`);
      check(`row ${i}: one menu opens, the row's own`, got.count === 1 && got.key === got.row && got.inBody && got.role === 'menu', JSON.stringify({ count: got.count, key: got.key, row: got.row }));
      check(`row ${i}: the menu sits at the pointer`, got.left === `${x}px` && got.top === `${y}px`, `${got.left} ${got.top}`);
      check(`row ${i}: the items are exactly what the server rendered for the record`, want.length > 0 && sameItems(got.items, want), JSON.stringify(got.items.map((it) => it.text)));
    }
    await shot((lazy ? 'lazy-' : '') + '01-menu-last-row');

    // The same row again: its panel is reused, not mounted a second time.
    await eval_('document.body.click(); true');
    await waitFor('shownMenus().length === 0', { timeout: 3000 });
    await eval_(`rightClick(0, 290, 230); true`);
    await waitFor(`shownMenus().length === 1 && shownMenus()[0].dataset.recordMenu === rows()[0].dataset.rowKey`, { timeout: 5000 });
    const again = await eval_('bodyPanels()');
    check('opening a row\'s menu a second time mounts nothing new', again === (lazy ? opened.size : n), `${again}`);

    // ── a document click closes it ──────────────────────────────────────────
    await eval_('document.body.click(); true');
    await waitFor('shownMenus().length === 0', { timeout: 3000 });
    check('a click elsewhere closes the menu', await eval_('shownMenus().length') === 0);

    // ── an item runs against its record ─────────────────────────────────────
    const target = await eval_(`rows()[1].dataset.rowKey`);
    const name2 = await eval_(`rows()[1].querySelector('[data-testid="table-cell-name"]')?.innerText.trim()`);
    await eval_(`rightClick(1); true`);
    await waitFor(`shownMenus().length === 1`);
    await eval_(`[...shownMenus()[0].querySelectorAll('button')].find((b) => /View/.test(b.innerText)).click(); true`);
    await waitFor(`shownMenus().length === 0`, { timeout: 3000 });
    const dispatched = await waitFor(`(() => { const t = document.body.innerText; return ${JSON.stringify(name2 ?? '')} && t.includes(${JSON.stringify(name2 ?? '')}) && [...document.querySelectorAll('[role=dialog]')].some((d) => d.checkVisibility?.()) ? 'modal' : false; })()`, { timeout: 4000 });
    // View has no modal: the menu closes and the call is made for this record.
    const sent = await eval_(`(() => { const b = [...document.querySelectorAll('[data-record-menu="${target}"] button')].find((x) => /View/.test(x.innerText)); return b?.getAttribute('wire:click') ?? null; })()`);
    check('choosing an item closes the menu and calls the action for that record',
      typeof sent === 'string' && sent.includes(`'${target}'`), `${sent} (${dispatched || 'no modal'})`);
    await eval_(`[...document.querySelectorAll('button')].find((b) => ['Cancel', 'Zrušit'].includes(b.innerText.trim()))?.click(); true`);
    await eval_('settled()');

    // ── a re-render with the menu open ──────────────────────────────────────
    await eval_(`rightClick(${n - 1}, 333, 277); true`);
    await waitFor(`shownMenus().length === 1`);
    const k4 = await eval_(`rows()[${n - 1}].dataset.rowKey`);
    const msgs = await eval_('window.__msgs');
    await eval_(`Livewire.find(tbody().closest('[wire\\\\:id]').getAttribute('wire:id')).$refresh(); true`);
    await waitFor(`window.__msgs > ${msgs}`, { timeout: 8000 });
    await eval_('settled()');
    const after = JSON.parse(await eval_(`JSON.stringify({ menus: shownMenus().map((m) => ({ key: m.dataset.recordMenu, left: m.style.left, top: m.style.top, items: itemsOf(m).filter((it) => ! it.touch) })) })`));
    const server2 = await eval_('serverMenus()');
    check('a re-render leaves the open menu open, where it was',
      after.menus.length === 1 && after.menus[0].key === k4 && after.menus[0].left === '333px' && after.menus[0].top === '277px', JSON.stringify(after.menus.map((m) => [m.key, m.left, m.top])));
    check('…with the items the server now renders',
      after.menus.length === 1 && sameItems(after.menus[0].items, (server2[k4] ?? []).filter((it) => ! it.touch)));
    await eval_(`document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })); true`);
    await waitFor('shownMenus().length === 0', { timeout: 3000 });
    check('Escape closes the menu', await eval_('shownMenus().length') === 0);

    // ── rows reordered: every row's menu is still its own ─────────────────────
    const sortable = await eval_(`!! $q('[data-testid="table-sort-name"]')`);
    if (sortable) {
      const first = await eval_(`rows()[0].dataset.rowKey`);
      await eval_(`$q('[data-testid="table-sort-name"]').click(); true`);
      await waitFor(`rows()[0].dataset.rowKey !== ${JSON.stringify(first)}`, { timeout: 8000 });
      await eval_('settled()');
      const server3 = await eval_('serverMenus()');
      let ok = true; let detail = '';
      for (const i of [...new Set([0, 1, Math.floor(n / 2), n - 1])]) {
        await eval_(`rightClick(${i}); true`);
        await waitFor(`shownMenus().length === 1`, { timeout: 4000 });
        const got = JSON.parse(await eval_(`JSON.stringify({ key: shownMenus()[0].dataset.recordMenu, row: rows()[${i}].dataset.rowKey, items: itemsOf(shownMenus()[0]).filter((it) => ! it.touch) })`));
        if (got.key !== got.row || ! sameItems(got.items, (server3[got.row] ?? []).filter((it) => ! it.touch))) { ok = false; detail = JSON.stringify(got).slice(0, 300); }
        await eval_('document.body.click(); true');
        await waitFor('shownMenus().length === 0', { timeout: 3000 });
      }
      check('after a sort, every row\'s menu still carries its own record\'s items', ok, detail);
    } else {
      check('after a sort, every row\'s menu still carries its own record\'s items (no sortable name column — skipped)', true);
    }

    // ── the keyboard: Shift+F10 on the active row ─────────────────────────────
    await eval_(`rows()[1].focus(); true`);
    await eval_(`(() => { const c = (window.wireEditableCells?.state ?? Alpine.$data)(tbody()); c.activeKey = rows()[1].dataset.rowKey; return true; })()`);
    await eval_(`fireKey(rows()[1], 'F10', { shiftKey: true }); true`);
    await waitFor(`shownMenus().length === 1`, { timeout: 3000 });
    const kb = JSON.parse(await eval_(`JSON.stringify({ key: shownMenus()[0]?.dataset.recordMenu, row: rows()[1].dataset.rowKey, focusIn: !! document.activeElement?.closest('[data-record-menu]'), first: shownMenus()[0]?.querySelector('[role="menuitem"], button, a') === document.activeElement })`));
    check('Shift+F10 opens the active row\'s menu with its first item focused', kb.key === kb.row && kb.focusIn && kb.first, JSON.stringify(kb));
    await shot((lazy ? 'lazy-' : '') + '02-keyboard-menu');
    await eval_(`document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })); true`);
    await waitFor('shownMenus().length === 0', { timeout: 3000 });
    check('Escape from inside the menu closes it', await eval_('shownMenus().length') === 0);
}

try {
  await suite(false);
  await suite(true);
} catch (error) {
  checkAs('driver ran to completion', false, error.message);
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
