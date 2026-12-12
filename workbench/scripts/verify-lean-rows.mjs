import { openPage, checker } from './lib/cdp.mjs';

/*
 * Lean rows do what the classic rows do (/previews/table-lean-rows against
 * /previews/table-lean-rows-classic — one table, `leanRows()` on and off).
 *
 * Under `Table::leanRows()` a row's buttons, menu items and record link carry
 * what they stand for as data (`data-wire-action`, `data-wire-record`,
 * `data-wire-modal`, the table's `data-wire-seal`; `x-navigate` on a link) and
 * the table's listener makes the call. Pest sees that markup; only a browser
 * can say the calls still go out — and that nothing else gets one. So the same
 * script runs on both pages:
 *
 *   - HTML in a cell that copies a lean button's attributes with a guessed
 *     seal, and then with another method's name: no call, the row unchanged;
 *   - with the table's bundle loaded twice, as a layout may load it: a plain
 *     action button, an action with a modal (and the modal's island),
 *     a group's item, a group's disabled item (no call), a context-menu item,
 *     a double click on the row, a navigating icon link (a SPA visit, not a
 *     page load) and the modal's own submit;
 *
 * and each step records the calls that reached the server and the islands
 * they asked for. The two pages must send the same list, and each must leave
 * the row with the value the call set. On the lean page, nothing inside a row
 * but the row itself carries a `wire:` attribute.
 */

const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const { check, finish } = checker();

const preload = `
  window.__lw = { sent: 0, done: 0, calls: [] };
  document.addEventListener('livewire:init', () => {
    Livewire.interceptMessage(({ message, onFinish }) => {
      window.__lw.sent++;
      onFinish(() => { window.__lw.done++; });
    });
  });
  // What went over the wire, read from the request body: the call, its
  // arguments and the island it asked for.
  const originalFetch = window.fetch;
  window.fetch = function (...args) {
    const target = typeof args[0] === 'string' ? args[0] : (args[0]?.url ?? '');
    if (target.includes('/livewire')) {
      try {
        for (const component of JSON.parse(args[1]?.body ?? '{}').components ?? []) {
          for (const call of component.calls ?? []) {
            window.__lw.calls.push([call.method, ...(call.params ?? [])].join('|')
              + (call.metadata?.island ? ' @' + call.metadata.island.name : ''));
          }
        }
      } catch (e) {}
    }
    return originalFetch.apply(this, args);
  };
`;

const helpers = `
  window.$row = (k) => document.querySelector('tbody tr[data-row-key="' + k + '"]');
  window.$cell = (k, c) => $row(k)?.querySelector('[data-testid=table-cell-' + c + ']')?.textContent.trim();
  window.$settled = (n) => window.__lw.done >= n && window.__lw.sent === window.__lw.done;
  window.$shown = (sel) => [...document.querySelectorAll(sel)].some((e) => e.offsetParent !== null || getComputedStyle(e).position === 'fixed' && getComputedStyle(e).display !== 'none');
  window.$rightClick = (el) => {
    const r = el.getBoundingClientRect();
    el.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, button: 2, clientX: r.left + 10, clientY: r.top + 5 }));
  };
  window.$center = (el) => { el.scrollIntoView({ block: 'center' }); const r = el.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; };
  window.$wireInRows = () => [...document.querySelectorAll('tbody tr[data-row-key] *')]
    .flatMap((el) => [...el.attributes].filter((a) => a.name.startsWith('wire:'))
      // The row's own morph keys — its selection cell, expander and context menu — stay.
      .filter((a) => ! (a.name === 'wire:key' && /^(sel|exp|ctx)-/.test(a.value))).map((a) => a.name + '=' + a.value)).length;
  window.__marker = 'same-document';
  true;
`;

async function run(variant) {
  const url = `${origin}/previews/table-${variant}`;
  const p = await openPage({ url, shotPrefix: `lean-rows-${variant}`, width: 1400, height: 1000, settle: 1500, preload });
  const { page, eval_, waitFor, shot } = p;
  const name = (s) => `${variant}: ${s}`;

  const sent = () => eval_('window.__lw.sent');
  const settle = async (before) => {
    await waitFor(`window.__lw.sent > ${before} && $settled(${before + 1})`, { timeout: 15000 });
    await eval_('new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(() => r(true))))');
  };
  const mouse = (type, x, y, clickCount) => page('Input.dispatchMouseEvent', { type, x, y, button: 'left', clickCount, buttons: type === 'mousePressed' ? 1 : 0 });
  const doubleClick = async (selector) => {
    const [x, y] = await eval_(`$center(document.querySelector('${selector}'))`);
    for (const n of [1, 2]) { await mouse('mousePressed', x, y, n); await mouse('mouseReleased', x, y, n); }
  };
  const closeModal = async () => {
    await eval_(`document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))`);
    await waitFor(`! $shown('[data-testid=modal-submit]')`, { timeout: 5000 }).catch(() => {});
  };

  try {
    await waitFor(`!! document.querySelector('tbody tr[data-row-key]') && !! window.Alpine && !! window.__lw`, { timeout: 15000 });
    await eval_(helpers);

    const wires = await eval_('$wireInRows()');
    if (variant === 'lean-rows') {
      check(name('nothing inside a row carries a wire: attribute but its own morph keys'), wires === 0, `${wires} found`);
    } else {
      check(name('the classic rows carry their wire: attributes'), wires > 0, `${wires} found`);
    }

    // An application layout and the table may each load the table's bundle. A
    // second copy must not add a second listener, or every call goes out twice
    // (the call list below would show it).
    const loadedTwice = await eval_(`new Promise((resolve) => {
      const src = [...document.scripts].find((s) => s.src.includes('wire-table-records'))?.src;
      if (! src) return resolve(false);
      const again = document.createElement('script');
      again.src = src + '&again=1';
      again.onload = () => resolve(true);
      document.head.appendChild(again);
    })`);
    check(name('the table bundle loads a second time'), loadedTwice === true);

    // 0. HTML in a cell that copies a lean button's attributes, with a guessed
    //    seal, makes no call — on either page.
    const forgedBefore = Number((await eval_(`$cell('7', 'amount')`))?.replace(/[^\d]/g, ''));
    let quiet = await sent();
    await eval_(`$row('7').querySelector('[data-testid=forged-call]').click()`);
    await new Promise((r) => setTimeout(r, 600));
    check(name('a forged copy of a lean button in a cell makes no call'), (await sent()) === quiet, `${(await sent()) - quiet} sent`);
    // …nor one that copies a real button's seal onto another action name it
    // does not offer, the closest stored content could come without the seal.
    if (variant === 'lean-rows') {
      quiet = await sent();
      await eval_(`(() => {
        const span = $row('7').querySelector('[data-testid=forged-call]');
        span.setAttribute('data-wire-action', 'call');
        span.click();
      })()`);
      await new Promise((r) => setTimeout(r, 600));
      check(name('…nor with another name in it'), (await sent()) === quiet, `${(await sent()) - quiet} sent`);
    }
    const forgedAfter = Number((await eval_(`$cell('7', 'amount')`))?.replace(/[^\d]/g, ''));
    check(name('…and the row is as it was'), forgedAfter === forgedBefore, `${forgedBefore} → ${forgedAfter}`);

    // 1. A plain action button.
    const amount = Number((await eval_(`$cell('1', 'amount')`))?.replace(/[^\d]/g, ''));
    let before = await sent();
    await eval_(`$row('1').querySelector('[data-testid=action-bump]').click()`);
    await settle(before);
    const bumped = Number((await eval_(`$cell('1', 'amount')`))?.replace(/[^\d]/g, ''));
    check(name('a row button makes its call'), bumped === amount + 10, `${amount} → ${bumped}`);

    // 2. An action with a modal: opens it, then submits it.
    before = await sent();
    await eval_(`$row('2').querySelector('[data-testid=action-rename]').click()`);
    await settle(before);
    await waitFor(`$shown('[data-testid=modal-submit]')`, { timeout: 5000 }).catch(() => {});
    check(name('a row button with a modal opens it'), await eval_(`$shown('[data-testid=modal-submit]')`));
    await eval_(`(() => { const i = [...document.querySelectorAll('input')].find((e) => e.offsetParent && (e.getAttribute('wire:model') ?? e.getAttribute('wire:model.live') ?? '').includes('name')) ?? [...document.querySelectorAll('[role=dialog] input')].find((e) => e.offsetParent); i.value = 'Renamed ${variant}'; i.dispatchEvent(new Event('input', { bubbles: true })); return true; })()`);
    before = await sent();
    await eval_(`document.querySelector('[data-testid=modal-submit]').click()`);
    await settle(before);
    await waitFor(`$cell('2', 'name') === 'Renamed ${variant}'`, { timeout: 5000 }).catch(() => {});
    check(name('…and its submit saves the row'), (await eval_(`$cell('2', 'name')`)) === `Renamed ${variant}`, await eval_(`$cell('2', 'name')`));

    // 3. A group's item.
    const three = Number((await eval_(`$cell('3', 'amount')`))?.replace(/[^\d]/g, ''));
    await eval_(`$row('3').querySelector('[data-testid=action-group-trigger]').click()`);
    await waitFor(`$shown('[data-testid=menu-action-halve]')`, { timeout: 5000 });
    // A disabled item makes no call.
    const idle = await sent();
    await eval_(`[...document.querySelectorAll('[data-testid=menu-action-locked]')].find((e) => e.offsetParent)?.click()`);
    await new Promise((r) => setTimeout(r, 400));
    check(name('a disabled group item makes no call'), (await sent()) === idle, `${(await sent()) - idle} sent`);
    before = await sent();
    await eval_(`[...document.querySelectorAll('[data-testid=menu-action-halve]')].find((e) => e.offsetParent).click()`);
    await settle(before);
    const halved = Number((await eval_(`$cell('3', 'amount')`))?.replace(/[^\d]/g, ''));
    check(name('a group item makes its call'), halved === Math.floor(three / 2), `${three} → ${halved}`);

    // 4. A context-menu item.
    const four = Number((await eval_(`$cell('4', 'amount')`))?.replace(/[^\d]/g, ''));
    await eval_(`$rightClick($row('4').querySelector('[data-testid=table-cell-status]'))`);
    await waitFor(`$shown('[data-record-menu] [data-testid^=menu-action-bump]')`, { timeout: 5000 });
    before = await sent();
    await eval_(`[...document.querySelectorAll('[data-record-menu] [data-testid^=menu-action-bump]')].find((e) => e.offsetParent).click()`);
    await settle(before);
    const fourAfter = Number((await eval_(`$cell('4', 'amount')`))?.replace(/[^\d]/g, ''));
    check(name('a context-menu item makes its call'), fourAfter === four + 10, `${four} → ${fourAfter}`);

    // 5. A double click on the row.
    before = await sent();
    await doubleClick(`tbody tr[data-row-key="5"] [data-testid=table-cell-status]`);
    await settle(before);
    await waitFor(`$shown('[data-testid=modal-submit]')`, { timeout: 5000 }).catch(() => {});
    check(name('a double click opens the row modal'), await eval_(`$shown('[data-testid=modal-submit]')`));
    await closeModal();

    await shot('01-after-calls');

    // 6. A navigating link: a SPA visit, the document stays.
    await eval_(`$row('6').querySelector('[data-testid=action-open]').click()`);
    await waitFor(`location.search.includes('opened=6')`, { timeout: 10000 }).catch(() => {});
    check(name('a row link navigates'), (await eval_('location.search')).includes('opened=6'), await eval_('location.search'));
    check(name('…without a page load'), (await eval_(`window.__marker ?? 'reloaded'`)) === 'same-document');

    // 7. Back to the table through history: the restored page registers its
    //    seal again, and a row button still makes its call.
    await eval_('history.back()');
    await waitFor(`! location.search.includes('opened=6') && !! $row('1')`, { timeout: 10000 });
    await waitFor(`!! window.Livewire.all().find((c) => c.el.contains($row('1')))`, { timeout: 10000 });
    await eval_('new Promise((r) => setTimeout(() => r(true), 300))');
    const backBefore = Number((await eval_(`$cell('1', 'amount')`))?.replace(/[^\d]/g, ''));
    before = await sent();
    await eval_(`$row('1').querySelector('[data-testid=action-bump]').click()`);
    await settle(before);
    await waitFor(`Number($cell('1', 'amount')?.replace(/[^\\d]/g, '')) === ${backBefore + 10}`, { timeout: 5000 }).catch(() => {});
    const backAfter = Number((await eval_(`$cell('1', 'amount')`))?.replace(/[^\d]/g, ''));
    check(name('after a navigation back, a row button makes its call'), backAfter === backBefore + 10, `${backBefore} → ${backAfter}`);

    // 8. The next page: its rows carry the same seal and make their calls.
    before = await sent();
    await eval_(`document.querySelector('[data-testid=table-page-next]').click()`);
    await settle(before);
    await waitFor(`!! $row('11')`, { timeout: 10000 });
    const elevenBefore = Number((await eval_(`$cell('11', 'amount')`))?.replace(/[^\d]/g, ''));
    before = await sent();
    await eval_(`$row('11').querySelector('[data-testid=action-bump]').click()`);
    await settle(before);
    const elevenAfter = Number((await eval_(`$cell('11', 'amount')`))?.replace(/[^\d]/g, ''));
    check(name('after a page change, a row button makes its call'), elevenAfter === elevenBefore + 10, `${elevenBefore} → ${elevenAfter}`);

    // The calls both pages make; step 9 is the lean page's alone.
    const shared = JSON.parse(await eval_('JSON.stringify(window.__lw.calls)'));

    // 9. Lean only: a real, sealed button re-aimed at a row that is not on the
    //    page reaches the server and is refused there — row 1 is on page 1.
    if (variant === 'lean-rows') {
      before = await sent();
      await eval_(`(() => {
        const real = $row('11').querySelector('[data-testid=action-bump]');
        const copy = real.cloneNode(true);
        copy.setAttribute('data-wire-record', '1');
        copy.setAttribute('data-testid', 'off-page-copy');
        real.parentNode.appendChild(copy);
        copy.click();
        return true;
      })()`);
      await settle(before);
      before = await sent();
      await eval_(`document.querySelector('[data-testid=table-page-prev]')?.click() ?? window.Livewire.all().find((c) => c.el.contains($row('11'))).$wire.call('previousPage')`);
      await settle(before);
      await waitFor(`!! $row('1')`, { timeout: 10000 });
      const oneAfter = Number((await eval_(`$cell('1', 'amount')`))?.replace(/[^\d]/g, ''));
      check(name('a sealed call for a row on another page changes nothing'), oneAfter === backAfter, `${backAfter} → ${oneAfter}`);
    }

    return { calls: shared, p };
  } catch (error) {
    check(name('driver ran without error'), false, error.message);
    return { calls: [], p };
  }
}

const lean = await run('lean-rows');
await lean.p.close();
const classic = await run('lean-rows-classic');
await classic.p.close();

const strip = (calls) => calls.filter((c) => ! c.startsWith('__') && ! c.startsWith('$'));
const a = strip(lean.calls).join('\n');
const b = strip(classic.calls).join('\n');
check('both pages send the same calls, to the same islands', a === b && a.length > 0, a === b ? `${strip(lean.calls).length} calls` : `lean:\n${a}\nclassic:\n${b}`);

finish({
  consoleErrors: [...lean.p.consoleErrors, ...classic.p.consoleErrors],
  badResponses: [...lean.p.badResponses, ...classic.p.badResponses],
  shotDir: lean.p.shotDir,
});
