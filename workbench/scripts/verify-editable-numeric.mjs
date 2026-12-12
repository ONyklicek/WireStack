import { openPage, checker, sleep, until } from './lib/cdp.mjs';

/*
 * Interactive CDP driver: a numeric inline cell the user only passes through
 * writes nothing (/previews/table-editable-numeric).
 *
 * A `TextInputColumn::numeric()` cell is an <input type="number">, and in a
 * grid the input is a few dozen pixels wide. The browser's stepper sat on the
 * right of it and covered most of the box: the click that only meant to focus
 * the cell landed on the down arrow, stepped 7 to 6, and the blur saved it —
 * one `updateTableCell` per numeric cell a user clicked into, and a changed
 * record nobody asked for. A focused number input also steps under the mouse
 * wheel, so scrolling the grid past it edited it the same way.
 *
 * Every click below lands where the stepper is (the right edge, lower half),
 * and every check reads the requests the browser really sent, not the markup.
 *
 * Usage:
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # in background
 *   node workbench/scripts/verify-editable-numeric.mjs
 */

const url = process.env.PREVIEW_URL ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews/table-editable-numeric`;

const { page, eval_, shot, shotDir, consoleErrors, badResponses, close, on } = await openPage({
  url, shotPrefix: 'editable-numeric', width: 1400, height: 1000, settle: 4000,
});

const { check, finish } = checker();

// Every cell write the page sends, read off the wire.
const writes = [];
await page('Network.enable', {});
on((msg) => {
  if (msg.method !== 'Network.requestWillBeSent' || msg.params.request.method !== 'POST') return;
  const body = msg.params.request.postData ?? '';
  if (body.includes('"updateTableCell"')) writes.push(body);
});

const input = (column, key) => `[data-testid=table-editable-${column}][data-record-key="${key}"] input`;

const mouse = async (type, x, y, extra = {}) => page('Input.dispatchMouseEvent', { type, x, y, button: 'left', clickCount: 1, ...extra });

/** Click where a number input's stepper sits: the right of its content box, lower half. */
const clickStepperSpot = async (selector) => {
  const box = JSON.parse(await eval_(`(() => {
    const el = document.querySelector('${selector}');
    el.scrollIntoView({ block: 'center', inline: 'center' });
    const r = el.getBoundingClientRect();
    const css = getComputedStyle(el);
    const inset = parseFloat(css.paddingRight) + parseFloat(css.borderRightWidth);
    // The stepper is drawn inside the content box, against its right edge.
    return JSON.stringify({ x: r.right - inset - 5, y: r.top + r.height * 0.7 });
  })()`));
  await sleep(100);
  for (const type of ['mouseMoved', 'mousePressed', 'mouseReleased']) await mouse(type, box.x, box.y);

  return box;
};

const value = (selector) => eval_(`document.querySelector('${selector}').value`);
const active = () => eval_(`document.activeElement?.closest('[data-column-name]')?.dataset.columnName ?? null`);
const blur = () => eval_('document.activeElement?.blur?.(); true');
const tab = async () => {
  await page('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
  await page('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
};

try {
  const key = await eval_(`document.querySelector('[data-testid=table-editable-quantity]')?.dataset.recordKey ?? null`);
  check('the fixture renders numeric cells', key !== null, String(key));

  // ─── A click into the cell focuses it, and changes nothing ──────────────────
  for (const column of ['quantity', 'unit_price']) {
    const selector = input(column, key);
    const before = await value(selector);

    await clickStepperSpot(selector);
    await sleep(300);
    const focused = await active();
    const after = await value(selector);
    await blur();
    await sleep(900);

    check(`a click on the ${column} cell focuses it`, focused === column, String(focused));
    check(`…and leaves its value alone (${before})`, after === before, `${before} → ${after}`);
  }

  check('passing through numeric cells by click writes nothing', writes.length === 0, `${writes.length} write(s)`);

  // ─── Nor does tabbing through them ──────────────────────────────────────────
  let mark = writes.length;
  await eval_(`document.querySelector('${input('product', key)}').focus(); true`);
  for (let i = 0; i < 3; i++) {
    await tab();
    await sleep(250);
  }
  await blur();
  await sleep(900);

  check('tabbing through the row unchanged writes nothing', writes.length === mark, `${writes.length - mark} write(s)`);

  // ─── Nor does scrolling the page over a focused one ─────────────────────────
  const qty = input('quantity', key);
  mark = writes.length;
  const before = await value(qty);
  const spot = await clickStepperSpot(qty);
  await sleep(200);
  await mouse('mouseWheel', spot.x - 10, spot.y, { deltaX: 0, deltaY: 120 });
  await sleep(400);
  const after = await value(qty);
  await blur();
  await sleep(900);

  check('the wheel over a focused number cell does not step it', after === before, `${before} → ${after}`);
  check('…and nothing is written', writes.length === mark, `${writes.length - mark} write(s)`);

  // ─── A real edit still saves, once (the recorder above is live) ─────────────
  mark = writes.length;
  await eval_(`document.querySelector('${qty}').focus(); true`);
  await sleep(200);
  await eval_(`(() => { const i = document.querySelector('${qty}'); i.select(); return true })()`);
  await page('Input.insertText', { text: String(Number(before) + 1) });
  await sleep(150);
  await tab();
  await until(async () => writes.length > mark, { timeout: 8000 }).catch(() => {});
  await sleep(600);

  check('an edit followed by Tab writes the cell once', writes.length - mark === 1, `${writes.length - mark} write(s)`);

  await shot('01-after');
} catch (err) {
  check('driver ran to completion', false, err?.message ?? String(err));
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
