import { openPage, until, sleep } from './lib/cdp.mjs';
const base = 'http://127.0.0.1:8091/previews';
const out = process.env.SHOT_DIR;
const targets = [
  ['tiptap-extensions', 'field-tiptap-extensions', null],
  ['tiptap-locked', 'field-tiptap-extensions-missing', `document.querySelector('[data-testid="form-editor-data.notes-locked"]')?.offsetParent !== null`],
  ['autosave', 'autosave', null],
];
for (const [name, path, wait] of targets) {
  for (const [label, width, height, mobile] of [['desktop', 1280, 800, false], ['phone', 390, 844, true]]) {
    const p = await openPage({ url: `${base}/${path}`, shotPrefix: `s213-${name}-${label}`, width, height, mobile, settle: 1500 });
    if (wait) await until(() => p.eval_(wait), { timeout: 8000 }).catch(() => null);
    if (name === 'autosave') {
      await p.eval_(`(() => { const el = document.querySelector('input[id$="title"]'); el.focus(); el.select(); })()`);
      await p.page('Input.insertText', { text: 'Pricing 2027 — draft' });
      await until(async () => (await p.eval_(`document.querySelector('[data-testid="form-autosave"]').dataset.status`)) === 'saved', { timeout: 8000 }).catch(() => null);
    }
    for (const dark of [false, true]) {
      await p.eval_(`document.documentElement.classList.toggle('dark', ${dark})`);
      await sleep(300);
      await p.shot(`${name}-${label}-${dark ? 'dark' : 'light'}`);
    }
    await p.close();
  }
}
