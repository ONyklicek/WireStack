import { execFileSync } from 'node:child_process';
import { writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { openPage, checker, until } from './lib/cdp.mjs';

/*
 * Table::performanceMode() on a wide editable grid
 * (/previews/table-performance-grid and /previews/table-performance-grid-on).
 *
 * What it is for: Tab from one cell to the next on a 500-row grid of twenty
 * editable cells a row took over a second. Not in JavaScript — a few ms of
 * script — but in the browser repainting: the whole grid is one composited
 * scroller layer, a focus ring moving inside it makes Chrome re-layerize
 * everything painted in that layer, and the cells' CSS transitions add a frame
 * of that per animation step. The mode drops the transitions inside the table
 * and paints every body row on its own layer (`will-change: opacity` on the
 * `<tr>`), so the step repaints one row.
 *
 * A row on a layer of its own is also a stacking context and a containing
 * block, which is what could break: anything that has to be painted ABOVE the
 * rows (the sticky header, a pinned column, the fill handle, a select's list, a
 * row's dropdown, the context menu) and anything positioned against the
 * viewport from inside a row. So every one of those is checked with a hit test
 * — `elementFromPoint` answers with whatever is painted on top there — on BOTH
 * variants, so a check that fails only with the mode on is the mode's fault.
 *
 *   1. at rest the two variants are laid out identically: same row heights,
 *      same column widths (at the top, middle and bottom of the page — an
 *      automatic table layout counts every row), same screenshot;
 *   2. the mode is exactly the attribute and its rules: rows on a layer,
 *      nothing in the table transitions — and without it, neither;
 *   3. Tab and Shift+Tab walk the cells, the arrows walk the rows;
 *   4. a typed value commits on Tab and lands in the database;
 *   5. a select cell's list opens next to its trigger, on top, and its pick is
 *      written;
 *   6. the fill handle sits on the focused cell, on top, and a drag fills;
 *   7. the sticky header stays over the rows when the page scrolls;
 *   8. a pinned column and the pinned actions column stay put, on top, when the
 *      grid scrolls sideways;
 *   9. the right-click menu and a row's action dropdown open on top;
 *  10. Tab step time at 100 and 500 rows, median of PERF_STEPS presses,
 *      without and with the mode: keydown to the end of the next frame, and
 *      keydown to the end of the last long task it caused (a transition keeps
 *      repainting after the first frame). Asserted only as "the mode settles
 *      faster at the largest size"; the numbers are printed and written to
 *      timings.json in the shot directory.
 *
 * Writes grid_rows (a note, a select, two filled cells) and does not put them
 * back; the sweep restores the preview database before every driver.
 *
 * Usage:
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # in background
 *   node workbench/scripts/verify-performance-mode.mjs
 *   PERF_ROWS=100 node workbench/scripts/verify-performance-mode.mjs   # skip 500
 *
 * Exit code 0 = all checks passed; 1 = a check failed.
 */

const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const db = process.env.PREVIEW_DB ?? 'vendor/orchestra/testbench-core/laravel/database/database.sqlite';
const sizes = (process.env.PERF_ROWS ?? '100,500').split(',').map(Number);
const steps = Number(process.env.PERF_STEPS ?? 7);
const urlOf = (variant, rows) => `${origin}/previews/table-performance-grid${variant === 'on' ? '-on' : ''}?rows=${rows}`;
const sql = (query) => execFileSync('sqlite3', ['-cmd', '.timeout 5000', db, query], { encoding: 'utf8' }).trim();

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url: urlOf('off', 100), shotPrefix: 'performance-mode', width: 1400, height: 1000, settle: 500,
});
const { check, finish } = checker();
const json = async (expression) => JSON.parse(await eval_(`JSON.stringify(${expression})`));

const helpers = `
  window.$table = () => document.querySelector('[data-fill-root] table');
  window.$rows = () => [...$table().tBodies[0].querySelectorAll(':scope > tr[data-row-key]')];
  window.$cell = (i, col) => $rows()[i].querySelector(':scope > td[data-column="' + col + '"]');
  window.$input = (i, col) => $cell(i, col).querySelector('input');
  window.$centre = (el) => { const r = el.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; };
  // Whatever is painted on top at the element's centre belongs to it.
  window.$onTop = (el) => { const p = $centre(el); const hit = document.elementFromPoint(p.x, p.y); return !! hit && (el === hit || el.contains(hit)); };
  // The list a select cell opens: the column's one list, cloned into <body>.
  window.$panel = () => [...document.body.children].filter((el) => el.querySelector?.('[role=listbox]'))
    .flatMap((el) => [...el.querySelectorAll('[x-ref=panel]')]).find((p) => p.style.display !== 'none' && p.getClientRects().length > 0);
  window.$busy = 0;
  Livewire.interceptMessage(({ onFinish }) => { window.$busy++; onFinish(() => { window.$busy--; }); });
  true;
`;

const load = async (variant, rows) => {
  await page('Page.navigate', { url: urlOf(variant, rows) });
  await until(() => eval_(`!! window.Alpine && !! window.Livewire && document.querySelectorAll('[data-fill-root] tbody > tr[data-row-key]').length >= ${rows}`).catch(() => false), { timeout: 180000, interval: 250 });
  await eval_(helpers);
  // The cells initialise on first focus; everything else has to have run.
  await eval_(`new Promise((r) => requestAnimationFrame(() => setTimeout(r, 300)))`);
};

const key = async (name, { shift = false } = {}) => {
  const codes = { Tab: 9, ArrowDown: 40, ArrowUp: 38, Escape: 27 };
  const base = { key: name, code: name, windowsVirtualKeyCode: codes[name], modifiers: shift ? 8 : 0 };
  await page('Input.dispatchKeyEvent', { type: 'rawKeyDown', ...base });
  await page('Input.dispatchKeyEvent', { type: 'keyUp', ...base });
};

const mouse = async (x, y, { button = 'left' } = {}) => {
  await page('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y });
  await page('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button, clickCount: 1 });
  await page('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button, clickCount: 1 });
};

const clickCentre = async (expression) => {
  const p = await json(`(() => { const el = ${expression}; el.scrollIntoView({ block: 'center', inline: 'center' }); return $centre(el); })()`);
  await mouse(p.x, p.y);
};

const settle = () => until(() => eval_(`window.$busy === 0`), { timeout: 20000 });

/** Geometry a reader would see change: row heights and header cell widths. */
const geometry = () => json(`({
  rows: $rows().slice(0, 12).map((r) => Math.round(r.getBoundingClientRect().height * 10) / 10),
  columns: [...$table().tHead.rows[0].cells].map((c) => Math.round(c.getBoundingClientRect().width * 10) / 10),
  width: Math.round($table().getBoundingClientRect().width),
})`);

/**
 * Header cell widths with the page scrolled to the top, the middle and the
 * bottom. The table lays its columns out automatically, from every row: a
 * containment or a skipped row (content-visibility) stops counting towards that
 * and the widths move as the page scrolls. A layer must not.
 */
const widthsAcrossScroll = async () => {
  const out = [];
  for (const at of [0, 0.5, 1]) {
    await eval_(`(() => { scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * ${at}); return true; })()`);
    await eval_(`new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(r, 200))))`);
    out.push(await json(`[...$table().tHead.rows[0].cells].map((c) => Math.round(c.getBoundingClientRect().width * 10) / 10)`));
  }
  await eval_(`scrollTo(0, 0); true`);

  return out;
};

const shotAtRest = async (name) => {
  await eval_(`(() => { document.activeElement?.blur(); scrollTo(0, 0); document.querySelector('[data-fill-root]').scrollLeft = 0; return true; })()`);
  await eval_(`new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(r, 400))))`);
  const { data } = await page('Page.captureScreenshot', { format: 'png' });
  await writeFile(join(shotDir, `${name}.png`), Buffer.from(data, 'base64'));
  return data;
};

/*
 * "Paints the same", measured rather than compared byte for byte. On macOS the
 * two screenshots are identical. On a Linux runner (software raster, no GPU) a
 * row on a layer of its own rasterises the inputs in it a shade differently:
 * their borders, their shadow and the edges of their glyphs move by a few
 * levels, in every row — about one pixel in a hundred, none of it visible.
 *
 * So the shots are told apart pixel by pixel, and count as the same only when
 * every difference has that shape: it sits on an edge the reference shot
 * already draws (a pixel whose neighbours are not all its own colour), it does
 * not run on in a line for longer than an input is tall, and it stays a small
 * share of the frame. What the check is there to catch fails each of those: a
 * fill or a colour that changed differs inside a flat area, a row border that
 * went missing is a difference as long as the row is wide, a row that moved
 * differs over much of the frame.
 */
const PAINT_TOLERANCE = { share: 0.03, run: 48, flat: 0 };

const paintDiff = async (a, b) => JSON.parse(await eval_(`(async () => {
  const load = async (data) => {
    const bitmap = await createImageBitmap(await (await fetch('data:image/png;base64,' + data)).blob());
    const canvas = new OffscreenCanvas(bitmap.width, bitmap.height);
    const context = canvas.getContext('2d');
    context.drawImage(bitmap, 0, 0);
    return context.getImageData(0, 0, bitmap.width, bitmap.height);
  };
  const [one, two] = await Promise.all([load(${JSON.stringify(a)}), load(${JSON.stringify(b)})]);
  if (one.width !== two.width || one.height !== two.height) return JSON.stringify({ sizes: false });
  const { width, height } = one;
  const at = (image, x, y) => { const o = (y * width + x) * 4; return image.data[o] << 16 | image.data[o + 1] << 8 | image.data[o + 2]; };
  const edge = (x, y) => {
    const own = at(one, x, y);
    for (let dy = -1; dy <= 1; dy++) {
      for (let dx = -1; dx <= 1; dx++) {
        const nx = x + dx, ny = y + dy;
        if (nx >= 0 && ny >= 0 && nx < width && ny < height && at(one, nx, ny) !== own) return true;
      }
    }
    return false;
  };
  const differs = new Uint8Array(width * height);
  let pixels = 0, flat = 0;
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      if (at(one, x, y) === at(two, x, y)) continue;
      differs[y * width + x] = 1;
      pixels++;
      if (! edge(x, y)) flat++;
    }
  }
  let run = 0;
  for (let y = 0; y < height; y++) {
    for (let x = 0, n = 0; x < width; x++) { n = differs[y * width + x] ? n + 1 : 0; run = Math.max(run, n); }
  }
  for (let x = 0; x < width; x++) {
    for (let y = 0, n = 0; y < height; y++) { n = differs[y * width + x] ? n + 1 : 0; run = Math.max(run, n); }
  }
  return JSON.stringify({ sizes: true, pixels, share: pixels / (width * height), flat, run });
})()`));

const paintsTheSame = (diff) => diff.sizes
  && diff.share <= PAINT_TOLERANCE.share
  && diff.run <= PAINT_TOLERANCE.run
  && diff.flat <= PAINT_TOLERANCE.flat;

const views = [
  ['desktop', 1400, 1000, false],
  ['phone', 390, 844, true],
];

/** The interaction checks — run on both variants, so a failure on one is that variant's. */
const interact = async (variant) => {
  const tag = `[${variant}]`;

  // ── Tab, Shift+Tab, the arrows ────────────────────────────────────────
  await eval_(`(() => { const i = $input(3, 'note'); i.scrollIntoView({ block: 'center' }); i.focus(); return true; })()`);
  await waitFor(`document.activeElement === $input(3, 'note')`);
  await key('Tab');
  check(`${tag} Tab moves to the next cell of the row`, await waitFor(`document.activeElement === $input(3, 'c01')`, { timeout: 3000 }) === true);
  await key('Tab', { shift: true });
  check(`${tag} Shift+Tab moves back`, await waitFor(`document.activeElement === $input(3, 'note')`, { timeout: 3000 }) === true);

  await clickCentre(`$cell(5, 'name')`);
  await waitFor(`document.activeElement === $rows()[5]`, { timeout: 3000 });
  await key('ArrowDown');
  check(`${tag} ArrowDown moves the active row`, await waitFor(`document.activeElement === $rows()[6]`, { timeout: 3000 }) === true,
    await eval_(`document.activeElement?.getAttribute('data-row-key') ?? document.activeElement?.tagName`));

  // ── Editing: type, Tab, written ───────────────────────────────────────
  const rowKey = await eval_(`$rows()[2].getAttribute('data-row-key')`);
  const typed = `edited ${variant}`;
  await eval_(`(() => { const i = $input(2, 'c03'); i.scrollIntoView({ block: 'center' }); i.focus(); i.select(); return true; })()`);
  await waitFor(`document.activeElement === $input(2, 'c03')`);
  await page('Input.insertText', { text: typed });
  await key('Tab');
  await until(() => sql(`select c03 from grid_rows where id = ${rowKey}`) === typed, { timeout: 15000 });
  await settle();
  check(`${tag} a typed value commits on Tab and is written`, sql(`select c03 from grid_rows where id = ${rowKey}`) === typed);
  check(`${tag} …and the cell still shows it`, await eval_(`$input(2, 'c03').value`) === typed);
  check(`${tag} …and the focus went on to the next cell`, await eval_(`document.activeElement === $input(2, 'c04')`) === true);

  // ── A select cell's list ──────────────────────────────────────────────
  const selectKey = await eval_(`$rows()[4].getAttribute('data-row-key')`);
  await clickCentre(`$cell(4, 'status').querySelector('[aria-haspopup=listbox]')`);
  check(`${tag} a select cell's list opens`, await waitFor(`!! $panel()`, { timeout: 5000 }) === true);
  const list = await json(`(() => {
    const trigger = $cell(4, 'status').querySelector('[aria-haspopup=listbox]').getBoundingClientRect();
    const panel = $panel(); const r = panel.getBoundingClientRect();
    const near = Math.min(Math.abs(r.top - trigger.bottom), Math.abs(trigger.top - r.bottom)) < 40 && r.left < trigger.right && r.right > trigger.left;
    return { near, onTop: $onTop(panel.querySelector('[data-testid=select-option-overdue]')), trigger: [trigger.left, trigger.bottom], panel: [r.left, r.top] };
  })()`);
  check(`${tag} a select cell's list opens next to its trigger`, list.near, JSON.stringify(list));
  check(`${tag} …painted over the rows below it`, list.onTop);
  if (variant === 'on') await shot('on-select-open');
  const option = await json(`(() => { const o = $panel().querySelector('[data-testid=select-option-overdue]'); return $centre(o); })()`);
  await mouse(option.x, option.y);
  await until(() => sql(`select status from grid_rows where id = ${selectKey}`) === 'overdue', { timeout: 15000 });
  await settle();
  check(`${tag} …and its pick is written`, sql(`select status from grid_rows where id = ${selectKey}`) === 'overdue');
  await key('Escape');

  // ── The fill handle ───────────────────────────────────────────────────
  const fillKeys = await json(`[6, 7, 8].map((i) => $rows()[i].getAttribute('data-row-key'))`);
  await eval_(`(() => { const i = $input(6, 'c04'); i.scrollIntoView({ block: 'center' }); i.focus(); return true; })()`);
  await waitFor(`! document.querySelector('[data-fill-handle]').hidden`, { timeout: 3000 });
  const handle = await json(`(() => {
    const h = document.querySelector('[data-fill-handle]'); const hr = h.getBoundingClientRect(); const c = $cell(6, 'c04').getBoundingClientRect();
    const p = $centre(h);
    return { inside: p.x > c.left && p.x < c.right && p.y > c.top && p.y < c.bottom && c.right - p.x <= 24 && c.bottom - p.y <= 24, onTop: $onTop(h), size: [hr.width, hr.height] };
  })()`);
  check(`${tag} the fill handle sits on the focused cell's corner`, handle.inside, JSON.stringify(handle));
  check(`${tag} …painted over the row`, handle.onTop);
  const source = await eval_(`$input(6, 'c04').value`);
  await eval_(`(() => {
    const pointer = (type, x, y, target) => (target ?? window).dispatchEvent(new PointerEvent(type, { pointerId: 1, pointerType: 'mouse', isPrimary: true, bubbles: true, cancelable: true, clientX: x, clientY: y }));
    const h = document.querySelector('[data-fill-handle]'); const r = h.getBoundingClientRect();
    pointer('pointerdown', r.left + 4, r.top + 4, h);
    let p = $centre($cell(7, 'c04')); pointer('pointermove', p.x, p.y);
    p = $centre($cell(8, 'c04')); pointer('pointermove', p.x, p.y);
    pointer('pointerup', p.x, p.y);
    return true;
  })()`);
  const filled = () => fillKeys.slice(1).every((id) => sql(`select c04 from grid_rows where id = ${id}`) === source);
  await until(filled, { timeout: 15000 });
  await settle();
  check(`${tag} a fill drag writes the cells below`, filled(), JSON.stringify(fillKeys.map((id) => sql(`select c04 from grid_rows where id = ${id}`))));
  check(`${tag} …and they show it`, await eval_(`[7, 8].every((i) => $input(i, 'c04').value === ${JSON.stringify(source)})`) === true);
  await eval_(`document.activeElement?.blur(); true`);

  // ── The sticky header over the rows ───────────────────────────────────
  await eval_(`(() => { scrollTo(0, $rows()[40].getBoundingClientRect().top + scrollY - 200); return true; })()`);
  await waitFor(`Math.abs($table().tHead.getBoundingClientRect().top) < 4`, { timeout: 5000 }).catch(() => false);
  const header = await json(`(() => {
    const head = $table().tHead; const r = head.getBoundingClientRect();
    const box = document.querySelector('[data-fill-root]').getBoundingClientRect();
    const hit = document.elementFromPoint(box.left + box.width / 2, r.top + r.height / 2);
    return { top: Math.round(r.top), onTop: head.contains(hit), hit: hit?.tagName };
  })()`);
  check(`${tag} the sticky header pins to the top of the window`, Math.abs(header.top) < 4, `top=${header.top}`);
  check(`${tag} …painted over the rows scrolling under it`, header.onTop, `hit ${header.hit}`);
  if (variant === 'on') await shot('on-sticky-header');

  // ── Pinned columns stay put, on top ───────────────────────────────────
  const before = await json(`(() => { const r = $rows()[45]; r.scrollIntoView({ block: 'center' }); return { name: Math.round($cell(45, 'name').getBoundingClientRect().left), actions: Math.round(r.lastElementChild.getBoundingClientRect().right) }; })()`);
  await eval_(`(() => { const s = document.querySelector('[data-fill-root]'); s.scrollLeft = 900; return s.scrollLeft; })()`);
  await eval_(`new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)))`);
  const pinned = await json(`(() => {
    const s = document.querySelector('[data-fill-root]'); const name = $cell(45, 'name'); const actions = $rows()[45].lastElementChild;
    return { scrolled: s.scrollLeft, name: Math.round(name.getBoundingClientRect().left), actions: Math.round(actions.getBoundingClientRect().right), nameOnTop: $onTop(name), actionsOnTop: $onTop(actions.querySelector('button') ?? actions) };
  })()`);
  check(`${tag} the grid scrolls sideways`, pinned.scrolled > 0, `scrollLeft=${pinned.scrolled}`);
  check(`${tag} the pinned first column stays put, on top`, Math.abs(pinned.name - before.name) <= 1 && pinned.nameOnTop, JSON.stringify({ before, pinned }));
  check(`${tag} the pinned actions column stays put, on top`, Math.abs(pinned.actions - before.actions) <= 1 && pinned.actionsOnTop, JSON.stringify({ before, pinned }));
  if (variant === 'on') await shot('on-pinned-scrolled');
  await eval_(`document.querySelector('[data-fill-root]').scrollLeft = 0; true`);

  // ── The row's dropdown, and the right-click menu ──────────────────────
  await clickCentre(`$rows()[10].lastElementChild.querySelector('[aria-haspopup]')`);
  const dropdown = await waitFor(`(() => { const items = [...document.querySelectorAll('[role=menuitem], button')].filter((b) => b.textContent.trim() === 'Archive' && b.getClientRects().length > 0 && ! b.closest('[data-fill-root]')); return items.length ? $onTop(items[0]) : false; })()`, { timeout: 5000 });
  check(`${tag} a row's action dropdown opens on top of the rows`, dropdown === true);
  await key('Escape');
  await mouse(5, 5);

  const at = await json(`(() => { const c = $cell(12, 'name'); c.scrollIntoView({ block: 'center' }); return $centre(c); })()`);
  await mouse(at.x, at.y, { button: 'right' });
  const menu = await waitFor(`(() => { const m = [...document.querySelectorAll('[data-record-menu]')].find((p) => p.style.display !== 'none' && p.getClientRects().length > 0); return m ? $onTop(m.querySelector('button') ?? m) : false; })()`, { timeout: 5000 });
  check(`${tag} the right-click menu opens on top of the rows`, menu === true);
  if (variant === 'on') await shot('on-context-menu');
  await key('Escape');
  await mouse(5, 5);
};

/** keydown → the end of the frame it causes, per Tab, median of `steps`. */
const tabTiming = async (rows) => {
  const middle = Math.floor(rows / 2);
  await eval_(`(() => { const i = $input(${middle}, 'note'); i.scrollIntoView({ block: 'center' }); i.focus(); return true; })()`);
  await waitFor(`document.activeElement === $input(${middle}, 'note')`);
  await eval_(`new Promise((r) => setTimeout(r, 600))`);
  // Long tasks after the first frame count too: a transition the press started
  // repaints once per frame until it ends, and each of those frames is the cost
  // again. "Settled" is the end of the last long task, measured once the main
  // thread has been quiet for QUIET ms.
  await eval_(`(() => {
    window.__long = [];
    new PerformanceObserver((list) => list.getEntries().forEach((e) => window.__long.push(e.startTime + e.duration))).observe({ type: 'longtask' });
    return true;
  })()`);
  const QUIET = 600;
  const times = [];
  const settled = [];
  for (let i = 0; i < steps; i++) {
    await eval_(`(() => {
      window.__t = { start: 0, end: 0 };
      addEventListener('keydown', () => {
        window.__t.start = performance.now();
        requestAnimationFrame(() => setTimeout(() => { window.__t.end = performance.now(); }, 0));
      }, { capture: true, once: true });
      return true;
    })()`);
    await key('Tab');
    times.push(Math.round(await until(() => eval_(`window.__t.end ? window.__t.end - window.__t.start : 0`), { timeout: 60000, interval: 20 })));
    const last = await until(() => eval_(`(() => {
      const last = Math.max(window.__t.end, ...window.__long.filter((e) => e > window.__t.start));
      return performance.now() - last > ${QUIET} ? last : 0;
    })()`), { timeout: 60000, interval: 50 });
    settled.push(Math.round(last - await eval_(`window.__t.start`)));
  }
  const moved = await eval_(`document.activeElement === $input(${middle}, ${JSON.stringify(`c${String(steps).padStart(2, '0')}`)})`);

  const median = (list) => [...list].sort((a, b) => a - b)[Math.floor(list.length / 2)];

  return { median: median(times), settled: median(settled), times, settledTimes: settled, moved };
};

try {
  // ── 1 + 2. At rest, and what the mode is ──────────────────────────────
  await load('off', 100);
  const offGeometry = await geometry();
  const offScrolled = await widthsAcrossScroll();
  const offMarkup = await json(`({
    attribute: $table().hasAttribute('data-wire-performance-mode'),
    rules: [...document.querySelectorAll('style')].some((s) => s.textContent.includes('data-wire-performance-mode')),
    willChange: getComputedStyle($rows()[0]).willChange,
    transition: getComputedStyle($input(0, 'note')).transitionDuration,
  })`);
  check('[off] no attribute and no rules', ! offMarkup.attribute && ! offMarkup.rules, JSON.stringify(offMarkup));
  check('[off] rows are not layers, inputs transition', offMarkup.willChange === 'auto' && offMarkup.transition !== '0s', JSON.stringify(offMarkup));

  const restShots = {};
  for (const [view, width, height, mobile] of views) {
    await page('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
    for (const theme of ['light', 'dark']) {
      await eval_(`document.documentElement.classList.toggle('dark', ${theme === 'dark'}); true`);
      restShots[`off-${view}-${theme}`] = await shotAtRest(`off-${view}-${theme}`);
    }
  }
  await eval_(`document.documentElement.classList.remove('dark'); true`);
  await page('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1000, deviceScaleFactor: 1, mobile: false });

  await load('on', 100);
  const onGeometry = await geometry();
  const onScrolled = await widthsAcrossScroll();
  const onMarkup = await json(`({
    attribute: $table().hasAttribute('data-wire-performance-mode'),
    rules: [...document.querySelectorAll('style')].filter((s) => s.textContent.includes('data-wire-performance-mode')).length,
    willChange: $rows().every((r) => getComputedStyle(r).willChange === 'opacity'),
    headWillChange: getComputedStyle($table().tHead.rows[0]).willChange,
    transitions: [...$table().querySelectorAll('*')].filter((el) => getComputedStyle(el).transitionDuration.split(',').some((d) => parseFloat(d) > 0)).length,
  })`);
  check('[on] the table carries the attribute, the rules ship once', onMarkup.attribute && onMarkup.rules === 1, JSON.stringify(onMarkup));
  check('[on] every body row is on a layer of its own, the header row is not', onMarkup.willChange && onMarkup.headWillChange === 'auto', JSON.stringify(onMarkup));
  check('[on] nothing inside the table transitions', onMarkup.transitions === 0, `${onMarkup.transitions} element(s)`);
  check('at rest the rows are as tall with the mode as without it', JSON.stringify(onGeometry.rows) === JSON.stringify(offGeometry.rows), JSON.stringify({ off: offGeometry.rows, on: onGeometry.rows }));
  check('…the columns as wide', JSON.stringify(onGeometry.columns) === JSON.stringify(offGeometry.columns) && onGeometry.width === offGeometry.width);
  check('the column widths hold at the top, middle and bottom of the page, and match without the mode',
    onScrolled.every((w) => JSON.stringify(w) === JSON.stringify(offScrolled[0])) && offScrolled.every((w) => JSON.stringify(w) === JSON.stringify(offScrolled[0])),
    JSON.stringify({ off: offScrolled.map((w) => w.slice(0, 4)), on: onScrolled.map((w) => w.slice(0, 4)) }));

  for (const [view, width, height, mobile] of views) {
    await page('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
    for (const theme of ['light', 'dark']) {
      await eval_(`document.documentElement.classList.toggle('dark', ${theme === 'dark'}); true`);
      const data = await shotAtRest(`on-${view}-${theme}`);
      const diff = data === restShots[`off-${view}-${theme}`]
        ? { sizes: true, pixels: 0, share: 0, flat: 0, run: 0 }
        : await paintDiff(restShots[`off-${view}-${theme}`], data);
      check(`at rest it paints the same, ${view} ${theme}`, paintsTheSame(diff), `${JSON.stringify(diff)} — ${shotDir}/off-${view}-${theme}.png vs on-${view}-${theme}.png`);
    }
  }
  await eval_(`document.documentElement.classList.remove('dark'); true`);
  await page('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1000, deviceScaleFactor: 1, mobile: false });

  // ── 3–9. Everything a row on its own layer could break ────────────────
  await interact('on');
  await load('off', 100);
  await interact('off');

  // ── 10. What it is for ────────────────────────────────────────────────
  const timings = {};
  for (const rows of sizes) {
    for (const variant of ['off', 'on']) {
      await load(variant, rows);
      const t = await tabTiming(rows);
      timings[`${variant}-${rows}`] = t;
      console.log(`  Tab step, ${rows} rows, ${variant}: next frame median ${t.median} ms ${JSON.stringify(t.times)}; settled median ${t.settled} ms ${JSON.stringify(t.settledTimes)}`);
      check(`[${variant}] ${rows} rows: Tab walked ${steps} cells`, t.moved === true);
    }
  }
  await writeFile(join(shotDir, 'timings.json'), JSON.stringify(timings, null, 2));
  const largest = Math.max(...sizes);
  check(`at ${largest} rows a Tab step is faster with the mode`, timings[`on-${largest}`].settled < timings[`off-${largest}`].settled,
    `settled ${timings[`off-${largest}`].settled} → ${timings[`on-${largest}`].settled} ms, next frame ${timings[`off-${largest}`].median} → ${timings[`on-${largest}`].median} ms`);
} catch (error) {
  check('driver ran to the end', false, error.stack ?? String(error));
} finally {
  await close();
}

finish({ consoleErrors, badResponses, shotDir });
