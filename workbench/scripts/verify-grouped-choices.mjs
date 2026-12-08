import { openPage, checker } from './lib/cdp.mjs';

/*
 * CDP driver for grouped options and option descriptions on the two choice
 * fields that draw them (/previews/field-select-grouped and
 * /previews/field-checkbox-list-permissions).
 *
 * All of it is Alpine: the combobox builds its rows — headings included — in
 * the browser, and both lists filter there. What a markup test cannot see:
 *
 *   - a heading is drawn once per group, and leaves with its options;
 *   - the search finds an option by its description and by its group's heading,
 *     word by word (`invoices view` keeps one row);
 *   - the keyboard steps over a heading and over a disabled option;
 *   - on the checkbox list, a description match keeps the row and its group.
 */

const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const { check, finish } = checker();
const errors = { consoleErrors: [], badResponses: [] };

const type = (eval_, selector, text) => eval_(`(() => {
  const input = document.querySelector('${selector}');
  input.value = ${JSON.stringify(text)};
  input.dispatchEvent(new Event('input', { bubbles: true }));
  return true;
})()`);

// ── The multiple Select ─────────────────────────────────────────────────────
{
  const { eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } =
    await openPage({ url: `${origin}/previews/field-select-grouped`, shotPrefix: 'grouped-select' });
  errors.consoleErrors.push(...consoleErrors);
  errors.badResponses.push(...badResponses);
  errors.shotDir = shotDir;

  try {
    await eval_(`
      window.panel = () => [...document.querySelectorAll('[role=listbox]')].find((l) => l.offsetParent !== null);
      window.headings = () => [...(panel()?.querySelectorAll('[data-testid=select-group]') ?? [])].map((h) => h.textContent.trim());
      window.optionRows = () => [...(panel()?.querySelectorAll('[data-testid^=select-option-]') ?? [])].map((b) => b.dataset.testid.replace('select-option-', ''));
      window.root = () => document.querySelector('[data-testid=select-trigger]').closest('[x-data]');
      true;
    `);
    await waitFor(`typeof Alpine !== 'undefined' && !! document.querySelector('[data-testid=select-trigger]')`, 8000);

    await eval_(`document.querySelector('[data-testid=select-trigger]').click(), true`);
    await waitFor(`optionRows().length === 5`, 5000);

    check('both headings are drawn, each once', JSON.stringify(await eval_('headings()')) === JSON.stringify(['Invoices', 'Users']));
    check('a heading precedes its options', await eval_(`(() => {
      const items = [...panel().children].map((li) => li.querySelector('[data-testid=select-group]') ? 'H:' + li.textContent.trim() : li.querySelector('button')?.dataset.testid);
      return items.indexOf('H:Users') === items.indexOf('select-option-users.view') - 1;
    })()`));
    check('a description shows under its label', await eval_(`panel().textContent.includes('Sign in as another user.')`));
    check('a heading row is not an option', await eval_(`[...panel().querySelectorAll('li')].filter((li) => li.querySelector('[data-testid=select-group]')).every((li) => li.getAttribute('role') === 'presentation')`));
    await shot('open');

    await type(eval_, '[data-testid=select-search]', 'users');
    await waitFor(`optionRows().length === 2`, 5000);
    check('the heading finds its group', JSON.stringify(await eval_('optionRows()')) === JSON.stringify(['users.view', 'users.impersonate']));
    check('only the matching group keeps its heading', JSON.stringify(await eval_('headings()')) === JSON.stringify(['Users']));

    await type(eval_, '[data-testid=select-search]', 'another user');
    await waitFor(`optionRows().join() === 'users.impersonate'`, 5000).catch(() => {});
    check('the description finds its option', JSON.stringify(await eval_('optionRows()')) === JSON.stringify(['users.impersonate']));

    // "Impersonate" alone does not say "users"; its heading does. Waited on
    // the answer itself — the row count was 1 before this term too.
    await type(eval_, '[data-testid=select-search]', 'users impersonate');
    await waitFor(`optionRows().join() === 'users.impersonate' && headings().join() === 'Users'`, 5000).catch(() => {});
    check('heading and label words combine', JSON.stringify(await eval_('optionRows()')) === JSON.stringify(['users.impersonate']));

    await type(eval_, '[data-testid=select-search]', '');
    await waitFor(`optionRows().length === 5`, 5000);

    // Keyboard: ArrowDown from nothing lands on the first option, not on the
    // heading above it; past "Create invoices" it skips the disabled delete row.
    const key = (k) => eval_(`(() => {
      document.querySelector('[data-testid=select-search]').dispatchEvent(new KeyboardEvent('keydown', { key: '${k}', bubbles: true }));
      return true;
    })()`);
    await key('ArrowDown');
    await waitFor(`(window.wireEditableCells?.state ?? Alpine.$data)(root()).activeIndex === 0`, 3000);
    check('the keyboard starts on the first option', await eval_(`(window.wireEditableCells?.state ?? Alpine.$data)(root()).filteredKeys[(window.wireEditableCells?.state ?? Alpine.$data)(root()).activeIndex] === 'invoices.view'`));
    await key('ArrowDown');
    await key('ArrowDown');
    await waitFor(`(window.wireEditableCells?.state ?? Alpine.$data)(root()).filteredKeys[(window.wireEditableCells?.state ?? Alpine.$data)(root()).activeIndex] === 'users.view'`, 3000);
    check('the keyboard skips the disabled option and the heading', true);
    await key('Enter');
    await waitFor(`((window.wireEditableCells?.state ?? Alpine.$data)(root()).selected ?? []).includes('users.view')`, 3000);
    check('Enter picks the active option', true);
    await shot('picked');
  } finally {
    await close();
  }
}

// ── The CheckboxList ────────────────────────────────────────────────────────
{
  const FIELD = 'data.permissions';
  const { eval_, waitFor, shot, consoleErrors, badResponses, close } =
    await openPage({ url: `${origin}/previews/field-checkbox-list-permissions`, shotPrefix: 'grouped-checklist' });
  errors.consoleErrors.push(...consoleErrors);
  errors.badResponses.push(...badResponses);

  try {
    await eval_(`
      window.box = (v) => document.querySelector('[data-testid="form-checklist-${FIELD}-' + v + '"]');
      window.shown = () => [...document.querySelectorAll('input[type=checkbox][data-testid^="form-checklist-${FIELD}-"]')]
        .filter((i) => i.offsetParent !== null).map((i) => i.value);
      window.groupsShown = () => [...document.querySelectorAll('[data-testid="form-checklist-${FIELD}-group"]')]
        .filter((g) => g.offsetParent !== null).map((g) => g.querySelector('p').textContent.trim());
      true;
    `);
    await waitFor(`typeof Alpine !== 'undefined' && !! box('invoices.view')`, 8000);

    await type(eval_, '[data-testid="form-checklist-data.permissions-search"]', 'another user');
    await waitFor(`shown().length === 1`, 5000);
    check('checklist: the description finds its row', JSON.stringify(await eval_('shown()')) === JSON.stringify(['impersonate']));
    check('checklist: its group stays, the others go', JSON.stringify(await eval_('groupsShown()')) === JSON.stringify(['Other']));

    await type(eval_, '[data-testid="form-checklist-data.permissions-search"]', 'users');
    await waitFor(`shown().length === 2`, 5000);
    check('checklist: the heading finds its group', JSON.stringify(await eval_('shown()')) === JSON.stringify(['users.view', 'users.create']));

    await eval_(`document.querySelector('[data-testid="form-checklist-${FIELD}-select-all"]').click(), true`);
    await waitFor(`box('users.view').checked && box('users.create').checked`, 5000);
    check('checklist: select all takes the grouped matches', ! (await eval_(`box('invoices.view').checked`)));
    await shot('filtered');
  } finally {
    await close();
  }
}

finish(errors);
