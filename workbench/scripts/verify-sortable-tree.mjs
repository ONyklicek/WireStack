import { openPage, checker, sleep } from './lib/cdp.mjs';

/*
 * A tree: a Page composing WithTree, the workbench's site menu.
 *
 *   Home
 *   Products
 *     Software
 *       Analytics
 *       Reporting
 *     Hardware
 *   Company
 *     About us
 *     Careers
 *     Press
 *   Blog
 *   Contact
 *
 * What only a browser can say: that the list is a real ARIA tree to the
 * keyboard (one tab stop, arrows move the focus, Left/Right close and open),
 * that Shift+arrows move the focused node and the focus stays on it through the
 * re-render, that a real pointer drag dragged sideways changes a node's level,
 * and that a move the server refuses comes back where it was. Every move is put
 * back, so the menu ends as the seeder left it.
 */

const base = process.env.PREVIEW_BASE ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews`;
const { check, finish } = checker();

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url: `${base}/menu-tree`, shotPrefix: 'sortable-tree', width: 1200, height: 1000,
});

const SHIFT = 8;

const node = (title) => `[...document.querySelectorAll('li[data-tree-node]')].find((el) => el.querySelector('.wire-tree-row').textContent.trim().startsWith(${JSON.stringify(title)}))`;
const attr = (title, name) => eval_(`${node(title)}?.getAttribute(${JSON.stringify(name)}) ?? null`);
const keyOf = (title) => attr(title, 'data-key');
const focused = () => eval_(`document.activeElement?.matches('li[data-tree-node]') ? document.activeElement.querySelector('.wire-tree-row').textContent.trim().split(/\\s{2,}/)[0] : (document.activeElement?.tagName ?? null)`);
const order = (parentTitle) => eval_(`(() => {
  const parent = ${parentTitle === null ? "''" : `${node(parentTitle)}?.dataset.key`};
  return [...document.querySelectorAll('li[data-tree-node]')].filter((el) => el.dataset.parent === parent)
    .map((el) => el.querySelector('.wire-tree-row').textContent.trim().split(/\\s{2,}/)[0]);
})()`);

// A server answer has landed when no Livewire message is in flight any more —
// counted from interceptMessage's onFinish, which runs after the morph, not
// from fetch, which settles before it.
const settle = async () => {
  await sleep(150);
  await waitFor('(window.__treeInflight ?? 0) === 0', { timeout: 8000 });
  await sleep(100);
};

const press = async (key, modifiers = 0) => {
  const codes = { ArrowUp: 38, ArrowDown: 40, ArrowLeft: 37, ArrowRight: 39, Home: 36, End: 35 };
  await page('Input.dispatchKeyEvent', { type: 'rawKeyDown', key, code: key, windowsVirtualKeyCode: codes[key] ?? 0, modifiers });
  await page('Input.dispatchKeyEvent', { type: 'keyUp', key, code: key, windowsVirtualKeyCode: codes[key] ?? 0, modifiers });
};

const focusNode = (title) => eval_(`(${node(title)}).focus(); true`);

const centre = (expr) => eval_(`(() => { const r = (${expr}).getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2, h: r.height }; })()`);

try {
  await waitFor(`!! window.Alpine && document.querySelectorAll('li[data-tree-node]').length === 12`);

  // Count Livewire round trips, so a step waits for the server's answer
  // rather than for a fixed time.
  await eval_(`(() => {
    window.__treeInflight = 0;
    window.Livewire.interceptMessage(({ onFinish }) => {
      window.__treeInflight++;
      onFinish(() => { setTimeout(() => { window.__treeInflight--; }, 0); });
    });
    return true;
  })()`);

  await shot('01-tree');

  const aria = await eval_(`(() => {
    const tree = document.querySelector('[role="tree"]');
    const items = [...tree.querySelectorAll(':scope > li[role="treeitem"]')];
    return {
      label: tree.getAttribute('aria-label'),
      items: items.length,
      stops: items.filter((el) => el.getAttribute('tabindex') === '0').length,
      levels: items.map((el) => el.getAttribute('aria-level')).join(''),
    };
  })()`);
  check('the menu is an ARIA tree with one tab stop and its levels', aria.label === 'Site menu' && aria.items === 12 && aria.stops === 1 && aria.levels === '112332122211', JSON.stringify(aria));

  check('SortableJS is bound to the list', await eval_(`Object.keys(document.querySelector('[data-tree-list]')).some((key) => key.startsWith('Sortable'))`));

  // ── Keyboard: the focus ──────────────────────────────────────────
  await focusNode('Home');
  await press('ArrowDown');
  check('ArrowDown moves the focus to the next node', await focused() === 'Products', await focused());

  await press('ArrowRight');
  check('ArrowRight on an open node moves into its first child', await focused() === 'Software', await focused());

  await press('ArrowLeft');
  await settle();
  check('ArrowLeft on an open node closes it, and its children are not drawn', await attr('Software', 'aria-expanded') === 'false' && await eval_(`! ${node('Analytics')}`));
  check('the focus stays on the node that closed', await focused() === 'Software', await focused());

  await press('ArrowRight');
  await settle();
  check('ArrowRight opens it again', await attr('Software', 'aria-expanded') === 'true' && await eval_(`!! ${node('Analytics')}`));

  await press('ArrowLeft');
  await settle();
  await press('ArrowLeft');
  check('ArrowLeft on a closed node moves to its parent', await focused() === 'Products', await focused());
  await focusNode('Software');
  await press('ArrowRight');
  await settle();

  // ── Keyboard: the moves ──────────────────────────────────────────
  await focusNode('Hardware');
  await press('ArrowUp', SHIFT);
  await settle();
  check('Shift+ArrowUp moves the node above its sibling', JSON.stringify(await order('Products')) === '["Hardware","Software"]', JSON.stringify(await order('Products')));
  check('and the focus follows it through the re-render', await focused() === 'Hardware', await focused());

  await press('ArrowDown', SHIFT);
  await settle();
  check('Shift+ArrowDown puts it back', JSON.stringify(await order('Products')) === '["Software","Hardware"]');

  await focusNode('Careers');
  await press('ArrowLeft', SHIFT);
  await settle();
  check('Shift+ArrowLeft takes a node out of its parent, to just after it', JSON.stringify(await order(null)) === '["Home","Products","Company","Careers","Blog","Contact"]' && await attr('Careers', 'aria-level') === '1', JSON.stringify(await order(null)));

  await press('ArrowRight', SHIFT);
  await settle();
  check('Shift+ArrowRight puts it into the node above, as its last child', JSON.stringify(await order('Company')) === '["About us","Press","Careers"]', JSON.stringify(await order('Company')));

  await press('ArrowUp', SHIFT);
  await settle();
  check('and the menu is as it was', JSON.stringify(await order('Company')) === '["About us","Careers","Press"]');

  // Products carries two levels; inside Home it would be a fourth.
  await focusNode('Products');
  await press('ArrowRight', SHIFT);
  await settle();
  const status = await eval_(`document.querySelector('[data-testid="tree-status"]').textContent.trim()`);
  check('a move past maxDepth is refused and the node stays', await attr('Products', 'aria-level') === '1' && status.includes('3'), status);
  await shot('02-refused');

  // ── Pointer: a real drag, sideways into a level ──────────────────
  const blog = await keyOf('Blog');
  const contact = await keyOf('Contact');
  const from = await centre(`${node('Blog')}.querySelector('[data-tree-handle]')`);
  const to = await centre(node('Contact'));

  await page('Input.dispatchMouseEvent', { type: 'mousePressed', x: from.x, y: from.y, button: 'left', clickCount: 1 });
  const steps = 12;
  const target = { x: from.x + 40, y: to.y + to.h * 0.45 };
  for (let i = 1; i <= steps; i++) {
    await page('Input.dispatchMouseEvent', {
      type: 'mouseMoved', button: 'left', buttons: 1,
      x: from.x + ((target.x - from.x) * i) / steps,
      y: from.y + ((target.y - from.y) * i) / steps,
    });
    await sleep(40);
  }
  await sleep(200);
  const projected = await eval_(`document.querySelector('li[data-key="${blog}"]').style.getPropertyValue('--wire-tree-depth')`);
  check('mid-drag, the placeholder shows the level the drop would take', projected === '1', `depth ${projected}`);
  await shot('03-dragging');
  await page('Input.dispatchMouseEvent', { type: 'mouseReleased', x: target.x, y: target.y, button: 'left', clickCount: 1 });
  await settle();

  check('a drop below a node and to the right puts it inside that node', await attr('Blog', 'data-parent') === contact && await attr('Blog', 'aria-level') === '2', `parent ${await attr('Blog', 'data-parent')}`);
  check('the parent it went into is open and says so', await attr('Contact', 'aria-expanded') === 'true');
  await shot('04-dropped');

  // Put the menu back: out of Contact, then above it.
  await focusNode('Blog');
  await press('ArrowLeft', SHIFT);
  await settle();
  await press('ArrowUp', SHIFT);
  await settle();
  check('the menu ends as the seeder left it', JSON.stringify(await order(null)) === '["Home","Products","Company","Blog","Contact"]', JSON.stringify(await order(null)));
} catch (error) {
  check('the flow ran to the end', false, error.message);
  await shot('99-failed');
} finally {
  await close();
}

finish({ consoleErrors, badResponses, shotDir });
