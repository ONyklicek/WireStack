import { openPage, checker, until } from './lib/cdp.mjs';

/*
 * An application's own TipTap node, in the browser.
 *
 * The server half (RichContentExtensions / schemaUsing) has its own Pest tests;
 * what only a browser can show is the other half — that a node the editor was
 * taught through `window.WireTiptapExtensions` survives being loaded, edited and
 * written back, and that an editor which was NOT taught it refuses to touch the
 * value rather than writing it back without the node.
 *
 *  - /previews/field-tiptap-extensions: the declared script registers
 *    `nexusLink`; the stored link loads with its documentId, typing keeps it,
 *    and the extension's toolbar button inserts a second one.
 *  - /previews/field-tiptap-extensions-missing: the same field with no script,
 *    and …-undeclared: a field that never declared the node the server keeps;
 *    the editor locks, says so, and the field's value is still byte-for-byte the
 *    stored one after an attempt to type.
 */

const base = process.env.PREVIEW_BASE ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews`;
const { check, finish } = checker();

const ULID = '01hzy3k4m5n6p7q8r9s0t1v2w3';
const STORED = `{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"See "},{"type":"nexusLink","attrs":{"documentId":"${ULID}"},"content":[{"type":"text","text":"the price list"}]},{"type":"text","text":" first."}]}]}`;

const notes = `(() => {
  const host = Livewire.all().find((c) => c.$wire.get('data.notes') !== undefined);
  return host ? host.$wire.get('data.notes') : null;
})()`;

const links = (json) => {
  const found = [];
  const walk = (node) => {
    if (node?.type === 'nexusLink') found.push(node);
    (node?.content ?? []).forEach(walk);
  };
  walk(JSON.parse(json));
  return found;
};

// ─────────────── registered: load → edit → write back ───────────────
{
  const p = await openPage({ url: `${base}/field-tiptap-extensions`, shotPrefix: 'tiptap-extensions', settle: 500 });
  const { page, eval_, shot, shotDir, consoleErrors, badResponses, close } = p;

  const booted = await until(() => eval_(`!! document.querySelector('.ProseMirror[contenteditable="true"]')`), { timeout: 10000 }).catch(() => false);
  check('editor with a declared extension boots editable', !! booted);

  const rendered = await eval_(`(() => {
    const a = document.querySelector('.ProseMirror a[data-type="nexus-link"]');
    return a ? { id: a.getAttribute('data-document-id'), text: a.textContent } : null;
  })()`);
  check('stored nexusLink is parsed, not dropped', rendered?.id === ULID && rendered?.text === 'the price list', JSON.stringify(rendered));

  await eval_(`(() => {
    const pm = document.querySelector('.ProseMirror');
    pm.focus();
    const range = document.createRange();
    range.selectNodeContents(pm.querySelector('p'));
    range.collapse(false);
    const sel = getSelection(); sel.removeAllRanges(); sel.addRange(range);
  })()`);
  await page('Input.insertText', { text: ' Edited.' });

  const edited = await until(async () => {
    const value = await eval_(notes);
    return value && value.includes('Edited.') ? value : false;
  }, { timeout: 5000 }).catch(() => null);
  check('typing writes the field state', !! edited);

  const afterEdit = edited ? links(edited) : [];
  check('the link survives the edit with its attributes',
    afterEdit.length === 1 && afterEdit[0].attrs?.documentId === ULID && afterEdit[0].content?.[0]?.text === 'the price list',
    JSON.stringify(afterEdit));

  await eval_(`document.querySelector('button[title="Link a document"]').click()`);
  const inserted = await until(async () => {
    const value = await eval_(notes);
    return value && links(value).length === 2 ? value : false;
  }, { timeout: 5000 }).catch(() => null);
  check('the extension toolbar button runs its registered command', !! inserted);

  check('the registry is public and lists the extension',
    await eval_(`typeof window.WireTiptapExtensions.register === 'function' && window.WireTiptapExtensions.has('nexusLink')`));

  await shot('registered');
  finish({ consoleErrors, badResponses, shotDir });
  await close();
}

// ─────────────── declared and never loaded, or never declared: lock, keep the value ───────────────
for (const variant of ['missing', 'undeclared']) {
  const { check: check2, finish: finish2 } = checker();
  const p = await openPage({ url: `${base}/field-tiptap-extensions-${variant}`, shotPrefix: `tiptap-extensions-${variant}`, settle: 500 });
  const { page, eval_, shot, shotDir, consoleErrors, badResponses, close } = p;

  const alert = await until(() => eval_(`(() => {
    const el = document.querySelector('[data-testid="form-editor-data.notes-locked"]');
    return el && el.offsetParent !== null ? el.textContent.replace(/\\s+/g, ' ').trim() : false;
  })()`), { timeout: 10000 }).catch(() => null);
  check2(`${variant}: the editor says it is locked, and names the extension`, !! alert && alert.includes('nexusLink'), alert ?? 'not shown');

  check2(`${variant}: the locked editor is read-only`,
    await eval_(`document.querySelector('.ProseMirror')?.getAttribute('contenteditable') === 'false'`));

  await eval_(`document.querySelector('.ProseMirror')?.focus()`);
  await page('Input.insertText', { text: 'typed into a locked editor' });

  check2(`${variant}: the field value is byte-for-byte the stored one`, (await eval_(notes)) === STORED);

  await shot(`locked-${variant}`);
  finish2({ consoleErrors, badResponses, shotDir });
  await close();
}
