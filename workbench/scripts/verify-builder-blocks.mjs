import { openPage, checker, until } from './lib/cdp.mjs';

/*
 * CDP driver for fields inside a Builder's blocks that ask the server
 * (/previews/forms-builder-blocks).
 *
 * The server finds a block's field by its state path, and which block a row is
 * comes from the row's stored `type`. When that lookup ignored the type, a
 * searchable select inside a block searched nothing, and a Builder nested in a
 * block rendered its add, duplicate, move and remove buttons and none of them
 * did anything. Both are only visible in a browser: the buttons are there.
 */

const url = process.env.PREVIEW_URL ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews/forms-builder-blocks`;

const { eval_, waitFor, shot, close } =
  await openPage({ url, shotPrefix: 'builder-blocks' });

const { check, finish } = checker();

const inner = 'content.1.data.children';
const innerTexts = () => eval_(`
  [...document.querySelectorAll('input[wire\\\\:model*="${inner}."]')]
    .filter((el) => /\\.data\\.text$/.test(el.getAttribute('wire:model') ?? el.getAttribute('wire:model.live') ?? ''))
    .map((el) => el.value).join('|')
`);
const click = (testid) => eval_(`document.querySelector('[data-testid="${testid}"]')?.click() ?? 'missing'`);

try {
  await waitFor(`!! window.Alpine && !! document.getElementById('content.0.data.document')`);
  await shot('01-initial');

  // ── A searchable select inside a block searches the server ─────────────
  await eval_(`document.getElementById('content.0.data.document').click()`);
  check('the select in the block opens', !! (await waitFor(`!! document.querySelector('[data-testid="select-search"]')`, 5000)));

  await eval_(`
    (() => {
      const input = document.querySelector('[data-testid="select-search"]');
      input.value = 'pri';
      input.dispatchEvent(new Event('input', { bubbles: true }));
    })()
  `);

  const found = await until(async () => {
    const labels = await eval_(`[...document.querySelectorAll('[data-testid^="select-option-"]')].map((el) => el.innerText.trim()).join('|')`);

    return labels.includes('Pricing') ? labels : null;
  }, { timeout: 6000 });
  check('its search answers from the server', !! found && found.includes('Privacy policy') && ! found.includes('Product tour'), found ?? '(no results)');
  await shot('02-search');

  await eval_(`document.querySelector('[data-testid="select-option-01hx0"]')?.click()`);
  const picked = await until(async () => {
    const text = await eval_(`document.getElementById('content.0.data.document').innerText.trim()`);

    return text.includes('Pricing') ? text : null;
  }, { timeout: 5000 });
  check('and a result can be chosen', !! picked, picked ?? '(nothing chosen)');

  // ── A Builder nested in a block answers its buttons ───────────────────
  check('the nested builder renders its rows', (await innerTexts()) === 'First|Second', await innerTexts());

  await click(`form-builder-${inner}-add`);
  await waitFor(`!! document.querySelector('[data-testid="form-builder-${inner}-add-heading"]')`, { timeout: 5000 });
  await click(`form-builder-${inner}-add-heading`);
  const added = await until(async () => ((await innerTexts()) === 'First|Second|New heading' ? true : null), { timeout: 6000 });
  check('adding an inner block appends it, with the block\'s default', !! added, await innerTexts());

  await click(`form-builder-${inner}-clone-0`);
  const cloned = await until(async () => ((await innerTexts()) === 'First|First|Second|New heading' ? true : null), { timeout: 6000 });
  check('duplicating an inner block puts the copy below it', !! cloned, await innerTexts());

  await click(`form-builder-${inner}-move-up-3`);
  const moved = await until(async () => ((await innerTexts()) === 'First|First|New heading|Second' ? true : null), { timeout: 6000 });
  check('moving an inner block reorders it', !! moved, await innerTexts());

  await click(`form-builder-${inner}-remove-0`);
  const removed = await until(async () => ((await innerTexts()) === 'First|New heading|Second' ? true : null), { timeout: 6000 });
  check('removing an inner block takes it out', !! removed, await innerTexts());
  await shot('03-nested');

} finally {
  await close();
}

finish();
