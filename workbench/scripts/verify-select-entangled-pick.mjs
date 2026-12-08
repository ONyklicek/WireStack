import { openPage, checker } from './lib/cdp.mjs';

/*
 * Every combobox that holds its own value — a form Select bound to a Livewire
 * property, a table filter, a column filter, a query-builder rule — has no
 * `commit`: only an editable table cell hands its selection on that way. A pick
 * and a clear on each of them must land and leave the console clean; calling
 * the commit they never had threw a TypeError on every one (2.10.0 – 2.10.13).
 *
 * The driver walks every such combobox on each page: it opens the list, clicks
 * an option (the real button, so a throw reaches the console as it does for a
 * user), checks the pick landed, and clears a single select again.
 *   vendor/bin/testbench serve --host=127.0.0.1 --port=8085   # background
 *   node workbench/scripts/verify-select-entangled-pick.mjs
 */
const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const pages = (process.env.SELECT_PAGES ?? [
  'field-select',
  'field-select-long-search',
  'field-select-grouped',
  'forms-wizard-live',
  'table-native-filters',
  'table-column-filters',
  'table-column-filters-value-list',
  'table-filters-above',
].join(',')).split(',');

const { check, finish } = checker();
const consoleErrors = [];
const badResponses = [];
let shotDir;

for (const slug of pages) {
  const opened = await openPage({ url: `${origin}/previews/${slug}`, shotPrefix: 'select-entangled-pick' });
  const { eval_, waitFor, shot, close } = opened;
  shotDir = opened.shotDir;

  try {
    // The comboboxes that own their value: no `commit:` hand-off, no shared column list.
    const roots = `[...document.querySelectorAll('[x-data]')].filter((el) => {
      const x = el.getAttribute('x-data');
      return x.includes('wireSearchableSelect') && ! x.includes('commit:') && ! (window.wireEditableCells?.state ?? Alpine.$data)(el).panelId;
    })`;
    const count = await eval_(`${roots}.length`);
    check(`${slug}: has comboboxes that own their value`, count > 0, `${count}`);

    for (let i = 0; i < count; i++) {
      const data = `(window.wireEditableCells?.state ?? Alpine.$data)(${roots}[${i}])`;
      const name = `${slug} #${i + 1}`;
      const before = opened.consoleErrors.length;

      const target = await eval_(`(() => {
        const d = ${data};
        const held = d.multiple ? (d.selected ?? []).map(String) : [String(d.selected)];
        const pair = d.orderedOptions.find(([v]) => ! d.isOptionDisabled(v) && ! held.includes(String(v)));
        return pair ? { value: String(pair[0]), multiple: !! d.multiple, id: d.selectId } : null;
      })()`);
      if (! target) { check(`${name}: has an option to pick`, false); continue; }

      await eval_(`${data}.open = true`);
      await waitFor(`${data}.open === true`);
      // The option's own button, wherever the list was teleported to.
      const clicked = await eval_(`(() => {
        const button = [...document.querySelectorAll('[data-testid="select-option-${target.value}"]')]
          .find((b) => (window.wireEditableCells?.state ?? Alpine.$data)(b).selectId === ${JSON.stringify(target.id)});
        if (! button) return false;
        button.click();
        return true;
      })()`);
      check(`${name}: the option's button is there to click`, clicked);

      await waitFor(`${data}.isSelected(${JSON.stringify(target.value)})`).catch(() => {});
      check(`${name}: the pick lands`, await eval_(`${data}.isSelected(${JSON.stringify(target.value)})`));

      if (target.multiple) {
        await eval_(`${data}.open = false`);
      } else {
        const cleared = await eval_(`(() => { try { ${data}.clear(); return null } catch (e) { return String(e) } })()`);
        check(`${name}: clearing throws nothing`, cleared === null, cleared ?? '');
      }

      // A throw from the click handler goes to the console, not to this driver.
      await new Promise((resolve) => setTimeout(resolve, 50));
      const added = opened.consoleErrors.slice(before);
      check(`${name}: no error from the pick`, added.length === 0, added.slice(0, 1).join(''));
    }

    // The pick reaches the server too: a deferred entangle follows on the next roundtrip.
    if (slug === 'field-select') {
      const data = `(window.wireEditableCells?.state ?? Alpine.$data)(${roots}[0])`;
      await eval_(`${data}.select('editor')`);
      await eval_(`${data}.$wire.$commit()`);
      check(`${slug}: the Livewire property holds the pick`, await eval_(
        `Livewire.all().some((c) => JSON.stringify(c.snapshot?.data ?? {}).includes('"editor"'))`,
      ));
    }

    await shot(slug);
  } catch (error) {
    check(`${slug}: driver ran through`, false, String(error).split('\n')[0]);
  } finally {
    consoleErrors.push(...opened.consoleErrors.map((e) => `${slug}: ${e}`));
    badResponses.push(...opened.badResponses.filter((r) => ! r.includes('favicon')));
    await close();
  }
}

finish({ consoleErrors, badResponses, shotDir });
