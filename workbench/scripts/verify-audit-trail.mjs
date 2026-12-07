import { openPage, checker } from './lib/cdp.mjs';

/*
 * The audit trail row action, opened on the workbench invoice table.
 *
 * Regression: `AuditTrailAction` opened a slide-over that said "Are you sure you
 * want to perform this action?" over Cancel and Confirm, and none of the
 * record's history. The action gave the modal a heading and nothing to show,
 * which the modal runtime reads as a bare confirmation. Pest sees the markup;
 * this sees the panel slide in, read it, and close it again — on a desktop and
 * on a phone, light and dark.
 *
 * Driven on the routed invoice list, inside the admin shell, because that page
 * is laid out for a phone (the workspace preview is not: it is 752px wide at a
 * 390px viewport, so a phone shot of it shows the panel half off-screen).
 *
 * The fixture is the module demo seeder: the first invoice (INV-1001) carries
 * three entries (a creation and two edits), the next two one each.
 */

const base = process.env.PREVIEW_BASE ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews`;
const { check, finish } = checker();

// A fixed-position dialog has no offsetParent, so "visible" is a box with size.
const panel = `[...document.querySelectorAll('[role="dialog"]')].find(d => d.getBoundingClientRect().width > 0 && d.innerText.includes('Audit Trail'))`;

const viewports = [
  { name: 'desktop', width: 1400, height: 900, mobile: false },
  { name: 'phone', width: 390, height: 844, mobile: true },
];

const consoleErrors = [];
const badResponses = [];
let shotDir = '';

// One browser at a time: each run launches Chrome on the same DevTools port.
for (const vp of viewports) {
  const page_ = await openPage({ url: `${base}/routed/invoices`, shotPrefix: 'audit-trail', width: vp.width, height: vp.height, mobile: vp.mobile });
  const { page, eval_, waitFor, shot } = page_;
  shotDir = page_.shotDir;

  try {
    await waitFor(`!! window.Alpine && document.querySelectorAll('[data-testid="table-row"], [data-testid="table-card"]').length >= 3`);

    // The row with the three-entry history: INV-1001, the first invoice seeded.
    // Open its trail through the action button the table drew for that row.
    const opened = await eval_(`(() => {
      const buttons = [...document.querySelectorAll('button, a')]
        .filter(b => b.offsetParent !== null && b.innerText.trim() === 'Audit Trail');
      const scored = buttons.map(b => ({ b, row: b.closest('[data-testid="table-row"], [data-testid="table-card"], tr, li, article') }))
        .filter(x => x.row);
      const target = scored.find(x => x.row.innerText.includes('INV-1001'));
      if (! target) return false;
      target.b.scrollIntoView({ block: 'center' });
      target.b.click();
      return true;
    })()`);
    check(`[${vp.name}] the row offers an Audit Trail action`, opened === true);

    const shown = await waitFor(`(() => { const d = ${panel}; return !! d && d.querySelectorAll('time[datetime]').length > 0; })()`, { timeout: 8000 });
    check(`[${vp.name}] the slide-over opens onto the record's entries`, !! shown);

    const state = JSON.parse(await eval_(`(() => {
      const d = ${panel};
      if (! d) return JSON.stringify({});
      return JSON.stringify({
        entries: d.querySelectorAll('time[datetime]').length,
        text: d.innerText,
        submit: !! d.querySelector('[data-testid="modal-submit"]'),
        cancel: d.querySelector('[data-testid="modal-cancel"]')?.innerText.trim() ?? null,
        diffTables: d.querySelectorAll('table').length,
      });
    })()`));

    check(`[${vp.name}] all three of the record's entries are drawn`, state.entries === 3, `${state.entries} entries`);
    check(`[${vp.name}] each edit carries its diff`, state.diffTables >= 2, `${state.diffTables} tables`);
    check(`[${vp.name}] no confirmation sentence`, ! (state.text ?? '').includes('Are you sure'));
    check(`[${vp.name}] no submit button`, state.submit === false);
    check(`[${vp.name}] a Close button, nothing else`, state.cancel === 'Close', state.cancel);

    await shot(`${vp.name}-light`);

    await eval_(`document.documentElement.classList.add('dark'); true;`);
    await page('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value: 'dark' }] });
    await waitFor(`document.documentElement.classList.contains('dark')`);
    await shot(`${vp.name}-dark`);

    // Close it: the panel goes and nothing ran.
    await eval_(`(${panel})?.querySelector('[data-testid="modal-cancel"]')?.click(); true;`);
    const closed = await waitFor(`! (${panel})`, { timeout: 8000 });
    check(`[${vp.name}] Close takes the panel away`, !! closed);
  } catch (e) {
    console.error('DRIVER ERROR:', e.message);
    process.exitCode = 2;
  } finally {
    consoleErrors.push(...page_.consoleErrors);
    badResponses.push(...page_.badResponses);
    await page_.close();
  }
}

finish({ consoleErrors, badResponses, shotDir });
