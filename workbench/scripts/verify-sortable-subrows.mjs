import { openPage, checker, sleep } from './lib/cdp.mjs';

/*
 * CDP driver for what the drag controller treats as a row.
 *
 * In reorder mode the controller prepends a drag-handle cell to the rows of the
 * table body. It used to take "the rows" to be every `tr` below the <tbody> and
 * every `tr[wire:key]` below it for the drop payload — which, on a table with
 * sub-rows, is also the sub-row panel (`<tr wire:key="sub-rows-5">`, a direct
 * child of the same <tbody>) and every row of the table nested inside it. So a
 * nested row grew a handle, and a drop sent `sub-rows-5` to the server as a
 * record key (a 22P02 on PostgreSQL, whose integer column cannot hold it).
 *
 * Also driven here, because the fixture is the one that has all three:
 *
 * - the keyboard path — ArrowUp on a focused handle moves its row, its sub-row
 *   panel with it, and sends the same payload a drag would;
 * - `pausePolling()` — the table polls every 10s, i.e. `wire:poll.10s`, which
 *   the old `[wire:poll]` lookup never matched, so a drag never paused it;
 * - a pointerdown on a column's resize grip resizes it instead of starting a
 *   column drag (the header is draggable and resizable at once);
 * - the keyboard resize sends one request when the keys stop, not one per press.
 *
 * Nothing is written: the controller's Livewire handle is swapped for a
 * recorder before any drop, so the shared workbench tasks keep their order.
 *
 * Fixture: /previews/sortable-subrows (SortablePreview, variant `subrows`).
 *
 * Exit code 0 = all checks passed; 1 = a check failed; 2 = driver error.
 */

const url = process.env.PREVIEW_URL ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews/sortable-subrows`;

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url, shotPrefix: 'sortable-subrows', width: 1400, height: 1100, settle: 3500,
});
const { check, finish } = checker();

const key = async (name, code, vk) => {
  await page('Input.dispatchKeyEvent', { type: 'keyDown', key: name, code, windowsVirtualKeyCode: vk });
  await page('Input.dispatchKeyEvent', { type: 'keyUp', key: name, code, windowsVirtualKeyCode: vk });
};

const mouse = (type, x, y, buttons = 1) => page('Input.dispatchMouseEvent', {
  type, x, y, button: 'left', buttons, clickCount: type === 'mouseMoved' ? 0 : 1,
});

try {
  await eval_(`
    window.root = document.querySelector('[x-data*="wireSortable"]');
    window.d = (window.wireEditableCells?.state ?? Alpine.$data)(root);
    window.body = () => root.querySelector('table > tbody');
    window.direct = () => [...body().children];
    window.records = () => direct().filter((tr) => tr.matches('tr[data-row-key]'));
    window.others = () => direct().filter((tr) => ! tr.matches('tr[data-row-key]'));
    window.nestedRows = () => [...body().querySelectorAll(':scope table tr')];
    window.recordKeys = () => records().map((tr) => tr.dataset.rowKey);
    window.pollAttrs = () => [...root.closest('[wire\\\\:id]').querySelectorAll('*')]
      .concat([root.closest('[wire\\\\:id]')])
      .flatMap((el) => el.getAttributeNames().filter((a) => a.startsWith('wire:poll')));

    // Recorded, never sent: nothing in this driver writes to the shared tasks.
    window.sent = [];
    d.getLivewireComponent = () => ({ call: (method, ...args) => { sent.push({ method, args }); } });

    window.resizeCalls = 0;
    Livewire.hook('commit', ({ commit }) => {
      for (const call of commit.calls ?? []) {
        if (call.method === 'resizeTableColumn') resizeCalls++;
      }
    });
    true;
  `);

  await waitFor('records().length > 1 && nestedRows().length > 0');

  check('the fixture booted in reorder mode with sub-row panels and nested rows',
    await eval_('d.isReordering && records().length > 1 && others().length > 0 && nestedRows().length > 0'),
    `${await eval_('records().length')} records, ${await eval_('others().length')} other body rows, ${await eval_('nestedRows().length')} nested rows`);
  await shot('01-loaded');

  // ── 1. handles on record rows only ─────────────────────────────────────
  check('every record row leads with a drag handle',
    await eval_(`records().every((tr) => tr.firstElementChild.matches('.wire-sortable-handle-cell')
      && !! tr.firstElementChild.querySelector('.wire-sortable-handle'))`));
  check('a sub-row panel leads with an empty spacer, not a handle',
    await eval_(`others().every((tr) => tr.firstElementChild.matches('.wire-sortable-handle-cell')
      && ! tr.firstElementChild.querySelector('.wire-sortable-handle'))`),
    `${await eval_('others().filter((tr) => tr.querySelector(":scope > td > .wire-sortable-handle")).length')} panels with a handle`);
  check('no row of a nested sub-row table gets a handle cell',
    await eval_(`nestedRows().every((tr) => ! tr.querySelector('.wire-sortable-handle-cell'))`),
    `${await eval_('nestedRows().filter((tr) => tr.querySelector(".wire-sortable-handle-cell")).length')} of ${await eval_('nestedRows().length')}`);

  // ── 2. the keys a drop reads ───────────────────────────────────────────
  const keys = JSON.parse(await eval_('JSON.stringify(d.rowKeys(body()))'));
  check('the drop reads record keys only — no sub-row panel, no nested row',
    JSON.stringify(keys) === await eval_('JSON.stringify(recordKeys())') && keys.every((k) => /^\d+$/.test(k)),
    JSON.stringify(keys));

  // ── 3. keyboard move ───────────────────────────────────────────────────
  const [first, second] = keys;
  await eval_(`records()[1].querySelector('.wire-sortable-handle').focus(); true`);
  check('the handle is focusable',
    await eval_(`document.activeElement === records()[1].querySelector('.wire-sortable-handle')`));
  await key('ArrowUp', 'ArrowUp', 38);
  await waitFor('sent.length > 0', { timeout: 3000 });

  const call = JSON.parse(await eval_('JSON.stringify(sent[0] ?? null)'));
  check('ArrowUp on a handle sends the two rows that swapped, as a drop would',
    call?.method === 'reorderRows'
      && JSON.stringify(call.args[0]) === JSON.stringify([{ value: second, order: 1 }, { value: first, order: 2 }]),
    JSON.stringify(call));
  check('the row moved up in the page', (await eval_('recordKeys()[0]')) === second,
    await eval_('JSON.stringify(recordKeys().slice(0, 3))'));
  check('its sub-row panel moved with it',
    await eval_(`records()[0].nextElementSibling?.getAttribute('wire:key') === 'sub-rows-' + records()[0].dataset.rowKey`),
    await eval_(`records()[0].nextElementSibling?.getAttribute('wire:key')`));
  check('the focus stayed on the moved row\'s handle',
    await eval_(`document.activeElement === records()[0].querySelector('.wire-sortable-handle')`));
  await shot('02-keyboard-move');

  // ── 4. polling stands still during a drag ──────────────────────────────
  const polls = await eval_('pollAttrs().length');
  const pollNames = await eval_('JSON.stringify(pollAttrs())');
  await eval_('d.pausePolling(); true');
  const paused = await eval_('pollAttrs().length');
  await eval_('d.resumePolling(); true');
  const resumed = await eval_('pollAttrs().length');
  check('the table polls on an interval (wire:poll.10s)', polls > 0 && pollNames.includes('wire:poll.'), pollNames);
  check('a drag takes every poll off the component, and puts it back after',
    paused === 0 && resumed === polls, `${polls} → ${paused} → ${resumed}`);

  // ── 5. the resize grip is not a column drag handle ─────────────────────
  await eval_(`window.titleHead = () => root.querySelector('thead th[data-column="title"]'); true`);
  const grip = JSON.parse(await eval_(`(() => {
    const g = titleHead()?.querySelector('[data-column-resize]');
    if (! g) return 'null';
    const r = g.getBoundingClientRect();
    return JSON.stringify({ x: r.left + r.width / 2, y: r.top + r.height / 2 });
  })()`));
  check('the title header has a resize grip', !! grip);

  if (grip) {
    const orderBefore = await eval_('JSON.stringify(d.headerColumnOrder(root.querySelector("thead")))');
    const widthBefore = await eval_('titleHead().getBoundingClientRect().width');
    const sentBefore = await eval_('sent.length');

    await mouse('mouseMoved', grip.x, grip.y, 0);
    await mouse('mousePressed', grip.x, grip.y);
    for (let i = 1; i <= 6; i++) {
      await mouse('mouseMoved', grip.x + i * 12, grip.y);
      await sleep(30);
    }
    const draggingMid = await eval_('d.isDragging || !! document.querySelector(".wire-sortable-column-fallback")');
    await mouse('mouseReleased', grip.x + 72, grip.y);
    await sleep(300);

    const widthAfter = await eval_('titleHead().getBoundingClientRect().width');
    check('a pointerdown on the grip starts no column drag', draggingMid === false);
    check('…and resizes the column instead', widthBefore > 0 && widthAfter - widthBefore >= 40,
      `${Math.round(widthBefore)}px → ${Math.round(widthAfter)}px`);
    check('…and leaves the column order alone',
      await eval_('JSON.stringify(d.headerColumnOrder(root.querySelector("thead")))') === orderBefore
        && await eval_(`sent.slice(${sentBefore}).every((c) => c.method !== 'reorderColumns')`),
      orderBefore);
    await shot('03-resized');

    // ── 6. keyboard resize: one request when the keys stop ───────────────
    await waitFor('resizeCalls >= 1', { timeout: 5000 });
    await sleep(500);
    await eval_(`resizeCalls = 0; titleHead().querySelector('[data-column-resize]').focus(); true`);
    const before = await eval_('titleHead().getBoundingClientRect().width');
    for (let i = 0; i < 5; i++) {
      await key('ArrowRight', 'ArrowRight', 39);
      await sleep(40);
    }
    const immediate = await eval_('titleHead().getBoundingClientRect().width');
    await waitFor('resizeCalls >= 1', { timeout: 4000 });
    await sleep(800);
    check('the keyboard resize moves the column at once', immediate - before >= 60,
      `${Math.round(before)}px → ${Math.round(immediate)}px`);
    check('five key presses send one resize request, not five',
      await eval_('resizeCalls') === 1, `${await eval_('resizeCalls')} requests`);
  }

  await shot('04-final');
} catch (error) {
  console.error(error);
  process.exitCode = 2;
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
