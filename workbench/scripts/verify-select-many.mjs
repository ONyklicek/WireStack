import { openPage, checker } from './lib/cdp.mjs';

/*
 * A searchable Select with 5 000 options, driven from the keyboard.
 *
 * At this size every arrow key used to re-run the highlight binding of every
 * drawn option and recompute the whole ordered list two or three times. The
 * keyboard state now reaches only the two options it moves between, and the
 * list is computed once per change of what it depends on. What a user gets has
 * to be exactly what it was:
 *
 *  - ArrowDown / ArrowUp move one highlighted option, and `aria-activedescendant`
 *    on the trigger and on the listbox names it;
 *  - a disabled option is stepped over;
 *  - the pointer resting on an option highlights that one instead;
 *  - Enter picks the highlighted option, closes the list and shows its label;
 *    reopened, the picked option is marked selected (tint, tick, aria-selected);
 *  - typing narrows the list, and the keyboard then walks the matches;
 *  - Escape closes.
 *
 * Every option in the list is drawn — nothing is capped or windowed — so the
 * driver also checks the count.
 */

const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const { check, finish } = checker();

const { eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close, page } = await openPage({
  url: `${origin}/previews/field-select-many`,
  shotPrefix: 'select-many',
  width: 1200,
  height: 900,
  settle: 500,
});

const helpers = `
  window.$q = (s) => document.querySelector(s);
  window.trigger = () => $q('[data-testid="select-trigger"]');
  window.panel = () => [...document.querySelectorAll('[role="listbox"]')].find((l) => l.closest('[x-ref="panel"]') && l.getClientRects().length);
  window.options = () => [...document.querySelectorAll('[data-testid^="select-option-"]')];
  window.visibleOptions = () => options().filter((b) => b.getClientRects().length);
  window.highlighted = () => visibleOptions().filter((b) => b.classList.contains('bg-gray-100')).map((b) => b.dataset.testid.replace('select-option-', ''));
  window.search = () => [...document.querySelectorAll('[data-testid="select-search"]')].find((i) => i.getClientRects().length);
  window.key = (k) => (search() ?? trigger()).dispatchEvent(new KeyboardEvent('keydown', { key: k, bubbles: true, cancelable: true }));
  window.settled = () => new Promise((r) => requestAnimationFrame(() => setTimeout(() => r(true), 0)));
  true;
`;

const state = () => eval_(`(async () => { await settled(); const t = trigger(); const l = panel(); return JSON.stringify({
  open: !! l,
  active: t.getAttribute('aria-activedescendant'),
  listActive: l?.getAttribute('aria-activedescendant') ?? null,
  highlighted: highlighted(),
  label: t.innerText.trim(),
}); })()`).then(JSON.parse);

try {
  await waitFor(`!! window.Alpine && !! document.querySelector('[data-testid="select-trigger"]')`, { timeout: 15000 });
  await eval_(helpers);
  const id = await eval_(`trigger().id`);

  await eval_(`trigger().click(); true`);
  await waitFor(`!! panel() && visibleOptions().length > 0`, { timeout: 15000 });
  const count = await eval_(`options().length`);
  check('opening draws every one of the 5 000 options', count === 5000, `${count}`);
  let s = await state();
  check('nothing is highlighted on open', s.highlighted.length === 0 && ! s.active, JSON.stringify(s));

  // ── ArrowDown ×3 → the third option, one highlight, both activedescendants ──
  const lat = [];
  for (let i = 0; i < 3; i++) {
    const t0 = Date.now();
    await eval_(`key('ArrowDown'); settled()`);
    lat.push(Date.now() - t0);
  }
  s = await state();
  check('ArrowDown ×3 highlights the third option and only it', JSON.stringify(s.highlighted) === '["p0003"]', JSON.stringify(s.highlighted));
  check('aria-activedescendant names it on the trigger and the listbox', s.active === `${id}-option-p0003` && s.listActive === s.active, `${s.active} / ${s.listActive}`);

  // ── the disabled p0004 is stepped over ──
  await eval_(`key('ArrowDown'); true`);
  s = await state();
  check('a disabled option is stepped over', JSON.stringify(s.highlighted) === '["p0005"]' && s.active === `${id}-option-p0005`, JSON.stringify(s));

  await eval_(`key('ArrowUp'); true`);
  s = await state();
  check('ArrowUp steps back over it too', JSON.stringify(s.highlighted) === '["p0003"]', JSON.stringify(s.highlighted));

  // ── the pointer takes the highlight ──
  await eval_(`options()[9].dispatchEvent(new MouseEvent('mouseenter')); true`);
  s = await state();
  check('resting the pointer on an option highlights that one instead', JSON.stringify(s.highlighted) === '["p0010"]' && s.active === `${id}-option-p0010`, JSON.stringify(s));

  // ── Enter picks it ──
  await eval_(`key('Enter'); true`);
  await waitFor(`! panel()`, { timeout: 5000 });
  s = await state();
  check('Enter picks the highlighted option, closes the list and shows its label', ! s.open && s.label === 'Product 0010', JSON.stringify(s));
  await shot('01-picked');

  await eval_(`trigger().click(); true`);
  await waitFor(`!! panel()`, { timeout: 5000 });
  const picked = JSON.parse(await eval_(`(async () => { await settled(); const b = $q('[data-testid="select-option-p0010"]'); const li = b.closest('li'); const tick = b.querySelector('svg'); return JSON.stringify({ tint: b.classList.contains('bg-primary-50'), aria: li.getAttribute('aria-selected'), tick: !! tick && tick.style.display !== 'none', others: options().filter((o) => o.classList.contains('bg-primary-50')).length }); })()`));
  check('reopened, the picked option is marked selected and no other is', picked.tint && picked.aria === 'true' && picked.tick && picked.others === 1, JSON.stringify(picked));
  s = await state();
  check('…and the highlight starts over', s.highlighted.length === 0, JSON.stringify(s.highlighted));

  // ── typing narrows; the keyboard walks the matches ──
  await eval_(`(() => { const i = search(); i.focus(); i.value = '499'; i.dispatchEvent(new Event('input', { bubbles: true })); return true; })()`);
  await waitFor(`visibleOptions().length > 0 && visibleOptions().length < 50`, { timeout: 5000 });
  const matches = await eval_(`visibleOptions().map((b) => b.dataset.testid.replace('select-option-', ''))`);
  const expected = Array.from({ length: 5000 }, (_, i) => `p${String(i + 1).padStart(4, '0')}`).filter((v) => v.includes('499'));
  check('the search narrows to the matching options, in order', JSON.stringify(matches) === JSON.stringify(expected), JSON.stringify(matches));
  await eval_(`key('ArrowDown'); key('ArrowDown'); true`);
  s = await state();
  check('the keyboard walks the narrowed list', JSON.stringify(s.highlighted) === JSON.stringify([matches[1]]) && s.active === `${id}-option-${matches[1]}`, JSON.stringify(s));
  await eval_(`key('Enter'); true`);
  await waitFor(`! panel()`, { timeout: 5000 });
  s = await state();
  check('Enter picks from the narrowed list', s.label === `Product ${matches[1].slice(1)}`, s.label);

  // ── Escape ──
  await eval_(`trigger().click(); true`);
  await waitFor(`!! panel()`, { timeout: 5000 });
  await eval_(`key('Escape'); true`);
  await waitFor(`! panel()`, { timeout: 5000 });
  check('Escape closes the list', ! (await state()).open);

  console.log(`ArrowDown → settled frame at 5 000 options: ${lat.join(' / ')} ms`);
} catch (error) {
  check('driver ran to completion', false, error.message);
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
