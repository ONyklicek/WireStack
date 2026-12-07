import { openPage, checker } from './lib/cdp.mjs';

/*
 * A form Select bound to a Livewire property — the plain `Select::make()` — has
 * no `commit` of its own: only an editable table cell hands its selection on
 * that way. Picking an option must set the value and leave the console clean;
 * calling the commit it never had threw a TypeError on every pick.
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # background
 *   node workbench/scripts/verify-select-entangled-pick.mjs
 */
const url = process.env.PREVIEW_URL ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews/field-select`;

const { eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } =
  await openPage({ url, shotPrefix: 'select-entangled-pick' });
const { check, finish } = checker();

try {
  const root = `[...document.querySelectorAll('[x-data]')].find((el) => el.getAttribute('x-data').includes('wireSearchableSelect'))`;
  const data = `Alpine.$data(${root})`;

  check('the form select boots as the combobox', await eval_(`!! ${root}`));
  check('it has no commit of its own', await eval_(`! (${root}).getAttribute('x-data').includes('commit:')`));

  // What a click on an option runs; a throw here is what the user's console showed.
  const pick = (value) => eval_(`(() => { try { ${data}.select(${JSON.stringify(value)}); return null } catch (e) { return String(e) } })()`);
  const clear = () => eval_(`(() => { try { ${data}.clear(); return null } catch (e) { return String(e) } })()`);

  await eval_(`${data}.open = true`);
  await waitFor(`${data}.open === true`);
  const first = await pick('editor');
  check('picking an option throws nothing', first === null, first ?? '');
  check('the pick lands in the combobox', await eval_(`${data}.selected`) === 'editor');
  check('the list closes after the pick', await eval_(`${data}.open`) === false);

  // Deferred entangle: the property follows on the next roundtrip.
  await eval_(`${data}.$wire.$commit()`);
  check('the Livewire property holds the pick', await eval_(
    `Livewire.all().some((c) => JSON.stringify(c.snapshot?.data ?? {}).includes('"editor"'))`,
  ));

  const second = await pick('viewer');
  check('a second pick throws nothing', second === null, second ?? '');
  check('a second pick lands too', await eval_(`${data}.selected`) === 'viewer');

  const cleared = await clear();
  check('clearing throws nothing', cleared === null, cleared ?? '');
  check('clearing empties the selection', await eval_(`${data}.selected`) === null);

  await shot('after-picks');
} finally {
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}
