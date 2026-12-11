import { openPage, checker } from './lib/cdp.mjs';

/*
 * The media library kept per tenant, opened where there is no tenant.
 *
 * An application that migrates the media tenant column and leaves its library
 * in the admin zone — outside every tenant — used to get an empty library and
 * an upload that died as a 500. The library, the picker and the media field now
 * say why, and how to fix it. Pest asserts the markup; what this adds is that
 * the notice is what a person actually sees — laid out, legible in both
 * themes, inside the picker modal as well as on the page — and that nothing on
 * the way throws in the console.
 *
 * The workbench shares one library, so `previews/media-no-tenant` turns the
 * scope back on for its routes (Workbench\App\Http\Middleware\ScopeMediaByTenant).
 */

const origin = process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085';
const base = `${origin}/previews/media-no-tenant`;
const { check, finish } = checker();

const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = await openPage({
  url: `${base}/media`, shotPrefix: 'media-no-tenant', width: 1300, height: 900,
});

/** Whether an element is on screen with a size, rather than merely in the DOM. */
const shown = (selector) => eval_(`
  (() => {
    const el = document.querySelector(${JSON.stringify(selector)});
    if (! el) return false;
    const box = el.getBoundingClientRect();
    return box.width > 0 && box.height > 0 && getComputedStyle(el).visibility !== 'hidden';
  })()
`);

const textOf = (selector) => eval_(`document.querySelector(${JSON.stringify(selector)})?.innerText ?? ''`);

const theme = async (dark) => {
  await eval_(`document.documentElement.classList.${dark ? 'add' : 'remove'}('dark'); true;`);
  await page('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value: dark ? 'dark' : 'light' }] });
};

const go = async (url) => {
  await page('Page.navigate', { url });
  await waitFor(`document.readyState === 'complete' && !! window.Livewire`, { timeout: 15000 });
};

try {
  for (const [label, width, height, mobile] of [['desktop', 1300, 900, false], ['phone', 390, 844, true]]) {
    await page('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });

    // ── The library screen ──────────────────────────────────────────────
    await go(`${base}/media`);
    await waitFor(`!! document.querySelector('[data-testid="media-no-tenant"]')`, { timeout: 8000 });

    check(`${label}: the library says it belongs to a tenant`, await shown('[data-testid="media-no-tenant"]'));
    check(`${label}: and names both ways out`, (await textOf('[data-testid="media-no-tenant"]')).includes('WIRE_MEDIA_TENANCY=false'));
    check(`${label}: instead of an empty library`,
      (await eval_(`document.querySelectorAll('[data-testid="media-empty"], [data-testid="media-tile"], [data-testid="media-upload"]').length`)) === 0);

    for (const dark of [false, true]) {
      await theme(dark);
      await shot(`${label}-library-${dark ? 'dark' : 'light'}`);
    }
    await theme(false);

    // ── The media field, and the picker behind it ───────────────────────
    await go(`${base}/invoices/create`);
    await waitFor(`!! document.querySelector('[data-testid="media-field-no-tenant"]')`, { timeout: 8000 });

    check(`${label}: the media field says so in place of its button`,
      (await shown('[data-testid="media-field-no-tenant"]'))
        && (await eval_(`document.querySelectorAll('[data-testid="media-field-open"]').length`)) === 0);

    await eval_(`document.querySelector('[data-testid="media-field-no-tenant"]').scrollIntoView({ block: 'center' }); true;`);

    for (const dark of [false, true]) {
      await theme(dark);
      await shot(`${label}-field-${dark ? 'dark' : 'light'}`);
    }
    await theme(false);

    // Opened the way anything on the page opens it — the rich text editor's
    // image button does exactly this.
    const claimed = await eval_(`
      (() => {
        const request = new CustomEvent('wire-media-picker:open', { cancelable: true, detail: { token: 'driver', multiple: false, accepts: 'image/' } });
        window.dispatchEvent(request);
        return request.defaultPrevented;
      })()
    `);
    check(`${label}: the picker still answers when asked`, claimed === true);

    await waitFor(`!! document.querySelector('[data-testid="media-picker"] [data-testid="media-no-tenant"]')?.offsetParent`, { timeout: 8000 });
    check(`${label}: and says the same inside the modal`, await shown('[data-testid="media-picker"] [data-testid="media-no-tenant"]'));

    for (const dark of [false, true]) {
      await theme(dark);
      await shot(`${label}-picker-${dark ? 'dark' : 'light'}`);
    }
    await theme(false);
  }

  console.log(`Screenshots: ${shotDir}`);
} finally {
  await close();
}

finish({ consoleErrors, badResponses, shotDir });
