import { mkdir, writeFile, rm } from 'node:fs/promises';
import { spawn } from 'node:child_process';
import { setTimeout as sleep } from 'node:timers/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

/*
 * Capture preview screenshots with headless Chrome over the DevTools Protocol.
 * No Safari WebDriver required: clips each capture to its [data-preview-root]
 * element at 2x scale for crisp, framed previews.
 */

const previewBase = process.env.PREVIEW_BASE_URL ?? 'http://127.0.0.1:8085/previews';
// By name rather than by address, and only for the auth captures: WebAuthn's
// secure-context exception is written for `localhost`, and Laravel's passkey
// client refuses `127.0.0.1` outright — a passkey card captured there would
// photograph an error message.
const authBase = previewBase.replace('/previews', '').replace('127.0.0.1', 'localhost');
const chromeBin = process.env.CHROME_BIN
  ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const outputDir = new URL('../assets/previews/', import.meta.url);
const devtoolsPort = Number(process.env.CHROME_PORT ?? 9333);

// Component / variant previews captured from the runtime.
const fieldSlugs = [
  'text-input', 'textarea', 'select', 'checkbox', 'checkbox-list', 'radio',
  'radio-color', 'radio-sizes', 'radio-segmented', 'radio-buttons', 'toggle',
  'slider', 'tags', 'rating', 'otp-input', 'key-value',
  'date-time-picker', 'file-upload',
  'code-editor', 'markdown-editor', 'rich-editor', 'money-input', 'phone-input',
  'alert', 'button', 'placeholder', 'html',
  'radio-no-indicator', 'radio-inline', 'radio-descriptions', 'radio-option-colors', 'radio-boolean', 'toggle-colours', 'slider-color', 'slider-no-value', 'rating-half', 'rating-scale', 'rating-colour', 'otp-masked', 'markdown-live', 'code-no-lines', 'file-upload-avatar', 'select-multiple', 'tiptap-toolbar', 'tiptap-no-toolbar', 'color-picker-swatches',
];

const captures = [
  { slug: 'forms-overview', path: 'forms-overview' },
  { slug: 'forms-repeater', path: 'forms-repeater' },
  {
    slug: 'forms-builder',
    path: 'forms-builder',
    // The picker is what makes a builder a builder, so the shot has it open.
    action: `document.querySelector('[data-testid="form-builder-content-add"]')?.click();`,
  },
  { slug: 'table-overview', path: 'table-overview' },
  { slug: 'table-actions-quiet', path: 'table-actions-quiet' },
  { slug: 'table-selection', path: 'table-selection' },
  { slug: 'table-subrows', path: 'table-subrows' },
  { slug: 'table-summary', path: 'table-summary' },
  { slug: 'table-image-gallery', path: 'table-image-gallery' },
  { slug: 'table-subrows-limit', path: 'table-subrows-limit' },
  { slug: 'table-subrows-filter', path: 'table-subrows-filter' },
  { slug: 'sortable-overview', path: 'sortable-overview' },
  { slug: 'sortable-detail', path: 'sortable-detail', fit: true },
  { slug: 'core-overview', path: 'core-overview' },
  { slug: 'palette', path: 'palette' },
  { slug: 'core-modal', path: 'core-modal', selector: '[role="dialog"] .transform', pad: 88 },
  {
    slug: 'core-toasts',
    path: 'core-toasts',
    fullPage: true,
    viewport: { width: 1440, height: 980 },
    // Toasts live in fixed viewport corners, so fire a representative set and
    // capture the whole frame instead of clipping to the panel.
    action: `
      const fire = (ev, detail) => window.dispatchEvent(new CustomEvent(ev, { detail }));
      fire('table-notification', { type: 'success', title: 'Deleted', message: 'Item deleted', actions: [{ label: 'Undo', event: 'demo-undo', color: 'primary', close: true }] });
      fire('table-notification', { type: 'warning', title: 'Action required', message: 'Payment needs review before it can settle.', duration: 0, actions: [{ label: 'Review now', event: 'demo-undo', close: true }] });
      ['success','error','warning','info','info'].forEach((t,i)=>fire('demo-stack',{type:t,message:'Stacked '+(i+1)}));
      for (let i=1;i<=8;i++) fire('demo-max',{type:['success','error','warning','info'][i%4],message:'Queued '+i});
    `,
  },
  { slug: 'widgets-overview', path: 'widgets-overview' },
  { slug: 'widgets-chart', path: 'widgets-chart' },
  { slug: 'widgets-bar-chart', path: 'widgets-bar-chart' },
  { slug: 'infolists-overview', path: 'infolists-overview' },
  { slug: 'infolists-entries', path: 'infolists-entries' },
  ...fieldSlugs.map((slug) => ({ slug: `field-${slug}`, path: `field-${slug}` })),
  // The pickers are photographed open: a closed one is an empty input.
  {
    slug: 'field-time-picker',
    path: 'field-time-picker',
    action: `document.querySelector('[data-testid="form-time-data.opens_at-toggle"]').click();`,
    alsoInclude: ['[data-testid="form-time-data.opens_at-dial"]'],
    wait: 700,
  },
  {
    slug: 'field-date-range-picker',
    path: 'field-date-range-picker',
    action: `document.querySelector('[data-testid="form-date-range-data.valid_from-toggle"]').click();`,
    alsoInclude: ['[data-testid="form-date-range-data.valid_from-panel"]'],
    wait: 700,
  },
  {
    slug: 'field-morph-to-select',
    path: 'field-morph-to-select',
    // A type, then a record of that type: the second list only fills once the
    // first has an answer, which is the whole point of the field.
    action: `
      (() => {
        const type = document.querySelector('[data-testid="form-select-data.subject-type"]');
        type.selectedIndex = 1;
        type.dispatchEvent(new Event('change', { bubbles: true }));
        setTimeout(() => {
          const record = document.querySelector('[data-testid="form-select-data.subject-record"]');
          record.selectedIndex = 2;
          record.dispatchEvent(new Event('change', { bubbles: true }));
        }, 900);
      })()
    `,
    wait: 1800,
  },
  {
    slug: 'field-signature-pad',
    path: 'field-signature-pad',
    // An empty canvas shows nothing a reader can recognise: sign it first.
    action: `
      (() => {
        const canvas = document.querySelector('canvas[data-testid$="-canvas"]');
        const rect = canvas.getBoundingClientRect();
        const at = (t) => ({
          x: rect.left + rect.width * (0.18 + 0.6 * t),
          y: rect.top + rect.height * (0.55 - 0.22 * Math.sin(t * Math.PI * 5) * (1 - t * 0.5)),
        });
        const fire = (type, p) => canvas.dispatchEvent(new PointerEvent(type, {
          bubbles: true, pointerId: 1, pointerType: 'mouse', isPrimary: true,
          buttons: type === 'pointerup' ? 0 : 1, clientX: p.x, clientY: p.y,
        }));
        fire('pointerdown', at(0));
        for (let i = 1; i <= 80; i++) fire('pointermove', at(i / 80));
        fire('pointerup', at(1));
      })()
    `,
    wait: 400,
  },
  {
    slug: 'field-signature-ink',
    path: 'field-signature-ink',
    // An empty canvas shows nothing a reader can recognise: sign it first.
    action: `
      (() => {
        const canvas = document.querySelector('canvas[data-testid$="-canvas"]');
        const rect = canvas.getBoundingClientRect();
        const at = (t) => ({
          x: rect.left + rect.width * (0.18 + 0.6 * t),
          y: rect.top + rect.height * (0.55 - 0.22 * Math.sin(t * Math.PI * 5) * (1 - t * 0.5)),
        });
        const fire = (type, p) => canvas.dispatchEvent(new PointerEvent(type, {
          bubbles: true, pointerId: 1, pointerType: 'mouse', isPrimary: true,
          buttons: type === 'pointerup' ? 0 : 1, clientX: p.x, clientY: p.y,
        }));
        fire('pointerdown', at(0));
        for (let i = 1; i <= 80; i++) fire('pointermove', at(i / 80));
        fire('pointerup', at(1));
      })()
    `,
    wait: 400,
  },
  {
    slug: 'field-signature-canvas',
    path: 'field-signature-canvas',
    // An empty canvas shows nothing a reader can recognise: sign it first.
    action: `
      (() => {
        const canvas = document.querySelector('canvas[data-testid$="-canvas"]');
        const rect = canvas.getBoundingClientRect();
        const at = (t) => ({
          x: rect.left + rect.width * (0.18 + 0.6 * t),
          y: rect.top + rect.height * (0.55 - 0.22 * Math.sin(t * Math.PI * 5) * (1 - t * 0.5)),
        });
        const fire = (type, p) => canvas.dispatchEvent(new PointerEvent(type, {
          bubbles: true, pointerId: 1, pointerType: 'mouse', isPrimary: true,
          buttons: type === 'pointerup' ? 0 : 1, clientX: p.x, clientY: p.y,
        }));
        fire('pointerdown', at(0));
        for (let i = 1; i <= 80; i++) fire('pointermove', at(i / 80));
        fire('pointerup', at(1));
      })()
    `,
    wait: 400,
  },
  // Variants and features shown inline on their own docs sections. Each one is
  // a workbench preview captured as it renders, clipped to its frame.
  ...[
    'field-checkbox-list-responsive', 'field-checkbox-list-permissions',
    'field-checkbox-list-choices', 'field-tiptap-tables', 'field-tiptap-default',
    'field-file-upload-document', 'table-column-surfaces',
    'table-select-cells', 'table-split-columns', 'table-editable-fill',
    'table-column-layout', 'table-column-filters', 'table-column-filters-row-operators',
    'table-paginated', 'table-empty-state',
    'table-header-actions-many', 'table-list', 'widgets-progress-list',
    'infolists-order',
  ].map((slug) => ({ slug, path: slug })),
  // Photographed open: a closed popover or menu shows only its trigger.
  {
    slug: 'table-column-filters-popover',
    path: 'table-column-filters-popover',
    action: `document.querySelector('[data-testid="column-filter-trigger-role"]').click();`,
    wait: 700,
  },
  {
    slug: 'table-actions-group',
    path: 'table-actions-group',
    action: `document.querySelector('[data-testid="action-group-trigger"]').click();`,
    wait: 700,
  },
  {
    slug: 'widgets-editable',
    path: 'widgets-editable',
    action: `document.querySelector('[data-testid="layout-edit"]').click();`,
    wait: 1000,
  },
  // Modals over the table they were opened from: the whole frame, since the
  // dimmed page behind is part of what a reader needs to see.
  { slug: 'table-modal-form', path: 'table-modal-form', fullPage: true, viewport: { width: 1440, height: 820 }, wait: 1200 },
  { slug: 'table-modal-wizard', path: 'table-modal-wizard', fullPage: true, viewport: { width: 1440, height: 640 }, wait: 1200 },
  {
    slug: 'table-modal-nested',
    path: 'table-modal-nested',
    fullPage: true,
    viewport: { width: 1440, height: 820 },
    // The second modal, opened from the first one's footer.
    action: `[...document.querySelectorAll('button')].find((b) => b.textContent.includes('Add a role first'))?.click();`,
    wait: 1400,
  },
  // Whole pages, framed by the viewport.
  { slug: 'task-board', path: 'task-board', fullPage: true, viewport: { width: 1440, height: 380 } },
  { slug: 'resource-manage', path: 'resource-manage', fullPage: true, viewport: { width: 1440, height: 520 } },
  // The tree, framed by its page: the menu as declared, first level open, not
  // reorderable, a drag held mid-way, and a move the depth limit refuses.
  { slug: 'tree-basic', path: 'menu-tree', pad: 24 },
  { slug: 'tree-collapsed', path: 'menu-tree-collapsed', pad: 24 },
  { slug: 'tree-readonly', path: 'menu-tree-readonly', pad: 24 },
  {
    slug: 'tree-dragging',
    path: 'menu-tree',
    // Held, not dropped: the placeholder shows the level the drop would take,
    // and letting go where it started writes nothing.
    drag: {
      from: `((t) => [...document.querySelectorAll('li[data-tree-node]')].find((el) => el.querySelector('.wire-tree-row').textContent.trim().startsWith(t)))('Blog').querySelector('[data-tree-handle]')`,
      to: `((t) => [...document.querySelectorAll('li[data-tree-node]')].find((el) => el.querySelector('.wire-tree-row').textContent.trim().startsWith(t)))('Contact')`,
      dx: 40,
      toFraction: 0.45,
    },
    pad: 24,
  },
  {
    slug: 'tree-refused',
    path: 'menu-tree',
    // Products carries two levels; inside Home it would be a fourth, past
    // maxDepth(3). The server refuses it and the status line says why.
    action: `
      (() => {
        const li = ((t) => [...document.querySelectorAll('li[data-tree-node]')].find((el) => el.querySelector('.wire-tree-row').textContent.trim().startsWith(t)))('Products');
        li.focus();
        li.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', shiftKey: true, bubbles: true, cancelable: true }));
      })()
    `,
    wait: 1800,
    pad: 24,
  },
  { slug: 'panels-editable', path: 'panels-editable', fullPage: true, viewport: { width: 1180, height: 330 } },
  {
    slug: 'resource-relation-manager',
    path: 'resource-edit',
    // The edit page is long; the relation manager under the form is the shot.
    action: `
      (() => {
        const heading = [...document.querySelectorAll('h2,h3,h4')].find((h) => h.textContent.trim() === 'Line items');
        let box = heading;
        while (box && !box.querySelector('[data-wire="table-toolbar"]')) box = box.parentElement;
        box?.setAttribute('data-capture', '');
      })()
    `,
    selector: '[data-capture]',
    pad: 24,
  },
  // Navigation, zones and long tables: the top of the page, framed by the viewport.
  { slug: 'layout-tags', path: 'layout-tags', fullPage: true, viewport: { width: 1000, height: 880 } },
  { slug: 'workspace', path: 'workspace', fullPage: true, viewport: { width: 1440, height: 820 } },
  { slug: 'zones', path: 'zones', fullPage: true, viewport: { width: 1440, height: 900 } },
  { slug: 'cluster-setup', path: 'zoned/admin/setup', fullPage: true, viewport: { width: 1440, height: 560 } },
  // The charts animate in: let them finish.
  { slug: 'menu-bar', path: 'zoned/bar', fullPage: true, viewport: { width: 1440, height: 780 }, action: 'void 0', wait: 2500 },
  { slug: 'table-row-color', path: 'table-row-color', fullPage: true, viewport: { width: 1440, height: 620 } },
  { slug: 'table-collapsible-groups', path: 'table-collapsible-groups', fullPage: true, viewport: { width: 1440, height: 620 } },
  { slug: 'table-subrows-fixed', path: 'table-subrows-fixed', fullPage: true, viewport: { width: 1440, height: 640 } },
  {
    slug: 'table-filters-above',
    path: 'table-filters-above',
    fullPage: true,
    viewport: { width: 1440, height: 760 },
    action: `document.querySelector('[data-testid="table-filters-trigger"]')?.click();`,
    wait: 900,
  },
  {
    slug: 'global-search',
    path: 'global-search',
    fullPage: true,
    viewport: { width: 1100, height: 620 },
    // Open the palette with its shortcut and type, so the shot shows results.
    action: `
      (async () => {
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', metaKey: true, ctrlKey: true, bubbles: true }));
        await new Promise((r) => setTimeout(r, 500));
        const input = document.querySelector('[role="dialog"] input, [data-wire="global-search-input"], input[type="search"]');
        if (input) {
          input.focus();
          input.value = 'INV';
          input.dispatchEvent(new Event('input', { bubbles: true }));
        }
      })()
    `,
    wait: 1600,
  },
  {
    slug: 'field-tiptap-mentions',
    path: 'field-tiptap-mentions',
    // Typed the way the suggestion plugin reads input, so the list opens.
    action: `
      (() => {
        const view = document.querySelector('[data-testid="form-editor-data.bio"] .ProseMirror');
        view.focus();
        const range = document.createRange();
        range.selectNodeContents(view);
        range.collapse(false);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
        document.execCommand('insertText', false, ' Follow up on #r');
      })()
    `,
    alsoInclude: ['.wire-mention-suggestions'],
    wait: 3000,
  },
  { slug: 'table-display-columns', path: 'table-display-columns' },
  {
    slug: 'table-trashed-filter',
    path: 'table-trashed-filter',
    action: `document.querySelector('[data-testid="table-filters-trigger"]')?.click();`,
    alsoInclude: ['[data-testid="table-filters-panel"]'],
    wait: 900,
  },
  {
    slug: 'table-ternary-range-filters',
    path: 'table-ternary-range-filters',
    action: `document.querySelector('[data-testid="table-filters-trigger"]')?.click();`,
    wait: 900,
  },
  // Core: actions, modals opened on mount, roles, schema blocks, widgets, entries.
  { slug: 'core-action-icon-button', path: 'core-action-icon-button' },
  { slug: 'core-action-sizes', path: 'core-action-sizes' },
  { slug: 'core-semantic-roles', path: 'core-semantic-roles' },
  { slug: 'core-modal-confirmation', path: 'core-modal-confirmation', fullPage: true, viewport: { width: 1440, height: 820 }, wait: 1200 },
  { slug: 'core-modal-slide-over', path: 'core-modal-slide-over', fullPage: true, viewport: { width: 1440, height: 820 }, wait: 1200 },
  { slug: 'core-modal-infolist', path: 'core-modal-infolist', fullPage: true, viewport: { width: 1440, height: 820 }, wait: 1200 },
  { slug: 'core-modal-footer-actions', path: 'core-modal-footer-actions', fullPage: true, viewport: { width: 1440, height: 820 }, wait: 1200 },
  { slug: 'table-modal-slideover-mobile', path: 'table-modal-slideover-mobile', fullPage: true, viewport: { width: 390, height: 844 }, wait: 1200 },
  { slug: 'table-modal-fullscreen-mobile', path: 'table-modal-fullscreen-mobile', fullPage: true, viewport: { width: 390, height: 844 }, wait: 1200 },
  {
    slug: 'core-toasts-only',
    path: 'core-toasts-only',
    fullPage: true,
    viewport: { width: 1440, height: 820 },
    action: `
      (() => {
        const fire = (ev, detail) => window.dispatchEvent(new CustomEvent(ev, { detail }));
        fire('table-notification', { type: 'success', title: 'Deleted', message: 'Item deleted', actions: [{ label: 'Undo', event: 'demo-undo', color: 'primary', close: true }] });
        fire('table-notification', { type: 'warning', title: 'Action required', message: 'Payment needs review before it can settle.', duration: 0, actions: [{ label: 'Review now', event: 'demo-undo', close: true }] });
        ['success', 'error', 'warning', 'info', 'info'].forEach((t, i) => fire('demo-stack', { type: t, message: 'Stacked ' + (i + 1) }));
        for (let i = 1; i <= 8; i++) fire('demo-max', { type: ['success', 'error', 'warning', 'info'][i % 4], message: 'Queued ' + i });
      })()
    `,
    wait: 900,
  },
  ...['core-callout-colors', 'core-callout-dismissible', 'core-empty-state', 'core-section', 'core-section-settings',
    'core-fieldset', 'core-flex', 'core-blade-tabs', 'core-blade-wizard', 'core-icons',
    'widgets-progress', 'widgets-list', 'widgets-table', 'widgets-custom',
    'infolists-text', 'infolists-icon', 'infolists-html', 'infolists-changes',
  ].map((slug) => ({ slug, path: slug })),
  {
    slug: 'widgets-dashboard-page',
    path: 'widgets-dashboard-page',
    action: `document.querySelector('[data-testid="widget-layout-edit"]').click();`,
    wait: 1200,
  },
  // The tour: a cookie set before the page loads, and cleared after, so no
  // later shot of the admin carries a tour over it.
  {
    slug: 'core-tour-welcome',
    path: 'zoned/admin/invoices',
    fullPage: true,
    viewport: { width: 1440, height: 820 },
    cookies: [{ name: 'wire-tour-welcome', value: '1' }],
    clearCookies: true,
  },
  {
    slug: 'core-tour-step',
    path: 'demo',
    fullPage: true,
    viewport: { width: 1440, height: 820 },
    wait: 2500,
    action: 'void 0',
    clearCookies: true,
  },
  // Table: one shot per column / filter section, written as the docs' code.
  ...['table-phone-column', 'table-badge-colors', 'table-badge-icons', 'table-badge-size',
    'table-boolean-basic', 'table-boolean-icons', 'table-boolean-labels', 'table-money-column',
    'table-text-column', 'table-metric-trend', 'table-export-defaults', 'table-poll-progress',
  ].map((slug) => ({ slug, path: slug })),
  ...['table-filter-select', 'table-filter-text'].map((slug) => ({
    slug, path: slug,
    action: `document.querySelector('[data-testid="table-filters-trigger"]')?.click();`,
    alsoInclude: ['[data-testid="table-filters-panel"]'],
    wait: 900,
  })),
  {
    slug: 'table-filter-date',
    path: 'table-filter-date',
    action: `
      (async () => {
        document.querySelector('[data-testid="table-filters-trigger"]').click();
        await new Promise((r) => setTimeout(r, 700));
        document.querySelector('[data-testid="form-date-range-tableState.filters.issued_at.from-toggle"]').click();
      })()
    `,
    alsoInclude: ['[data-testid="table-filters-panel"]', '[data-testid="form-date-range-tableState.filters.issued_at.from-panel"]'],
    wait: 900,
  },
  {
    slug: 'table-undoable-delete',
    path: 'table-undoable-delete',
    action: `
      (async () => {
        const p = (ms) => new Promise((r) => setTimeout(r, ms));
        const b = document.querySelectorAll('[data-testid="table-row-select"]');
        b[1].click(); await p(300); b[3].click(); await p(500);
        document.querySelector('[data-testid="bulk-action-delete"]').click(); await p(900);
        document.querySelector('[data-testid="confirmation-confirm"]').click();
      })()
    `,
    alsoInclude: ['[aria-live="polite"][role="status"]'],
    wait: 1200,
  },
  {
    slug: 'table-selection-range',
    path: 'table-selection-gestures',
    fullPage: true,
    viewport: { width: 1440, height: 620 },
    action: `
      (async () => {
        const rows = () => [...document.querySelectorAll('tbody tr')];
        const p = (ms) => new Promise((r) => setTimeout(r, ms));
        rows()[1].querySelector('td').click(); await p(400);
        for (let i = 1; i < 5; i++) {
          rows()[i].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', shiftKey: true, bubbles: true, cancelable: true }));
          await p(250);
        }
      })()
    `,
    wait: 900,
  },
  // Frames that are a fixed height: shot at the height of their content.
  ...[
    'forms-repeater-table', 'forms-repeater-controls', 'forms-grid-spans',
    'forms-tabs', 'forms-wizard', 'sortable-columns', 'sortable-everything',
  ].map((slug) => ({ slug, path: slug, fit: true })),

  // The page is tiptap-editor.md; the workbench route predates the name.
  { slug: 'field-tiptap-editor', path: 'field-tiptap' },

  // The two auth screens that are not component previews: they live outside
  // `/previews` because Fortify routes them, so these carry an absolute `url`.
  {
    slug: 'auth-login',
    url: `${authBase}/login`,
    selector: '[data-testid="admin-auth"]',
    pad: 24,
  },
  {
    slug: 'auth-register',
    url: `${authBase}/register`,
    selector: '[data-testid="admin-auth"]',
    pad: 24,
  },
  {
    slug: 'auth-two-factor',
    // Fortify serves the challenge from a half-authenticated session, so this
    // goes through the workbench route that puts its session key in place —
    // visiting the URL cold is a redirect to the login form.
    url: `${authBase}/previews/auth/two-factor`,
    selector: '[data-testid="admin-auth"]',
    pad: 24,
    action: `
      (() => {
        const first = document.querySelector('[data-testid="form-otp-code-0"]');
        first.focus();
        first.value = '129';
        first.dispatchEvent(new Event('input', { bubbles: true }));
      })()
    `,
    wait: 600,
  },
  // The code screens, before the signed-in ones: they are behind `guest`, and
  // the captures below sign the demo user in and leave them signed in — every
  // capture shares one browser.
  {
    slug: 'auth-code-challenge',
    // Through the workbench route that puts Fortify's pending-sign-in key in
    // place: the challenge is served from a half-authenticated session, and
    // visiting the URL cold is a redirect to the login screen.
    url: `${authBase}/previews/auth/second-factor-code`,
    selector: '[data-testid="admin-auth"]',
    pad: 24,
    // Three digits in, so the boxes are photographed doing the one thing that
    // makes them worth having: advancing themselves.
    action: `
      (() => {
        const first = document.querySelector('[data-testid="form-otp-code-0"]');
        first.focus();
        first.value = '483';
        first.dispatchEvent(new Event('input', { bubbles: true }));
      })()
    `,
    wait: 600,
  },
  {
    slug: 'auth-reset-code',
    url: `${authBase}/reset-password-code`,
    selector: '[data-testid="admin-auth"]',
    pad: 24,
  },
  {
    slug: 'auth-verify-email',
    // Signed in and *not* confirmed, which is a state rather than a URL: the
    // workbench route clears the column and hands over to Fortify's own screen.
    url: `${authBase}/previews/auth/verify-email`,
    selector: '[data-testid="admin-auth"]',
    pad: 24,
  },
  {
    slug: 'auth-verify-email-code',
    // The same unconfirmed state, answered by the code form instead of a link.
    url: `${authBase}/previews/auth/verify-email-code`,
    selector: '[data-testid="admin-auth"]',
    pad: 24,
  },
  {
    slug: 'profile-browser-sessions',
    // The route puts a second device in the sessions table first, so the card
    // shows a session that is not this one and the button that ends it.
    url: `${authBase}/previews/profile/browser-sessions`,
    selector: '[data-testid="profile-browser-sessions"]',
    pad: 0,
  },
  {
    slug: 'auth-passkeys',
    url: `${authBase}/previews/routed/users/profile`,
    selector: '[data-testid="profile-passkeys"]',
    pad: 16,
    // A real credential, from a virtual authenticator: the platform's dialog
    // cannot be scripted, and a card photographed empty would document the one
    // state the reader is trying to leave.
    webauthn: true,
    action: `
      (async () => {
        const input = document.querySelector('[data-testid="passkey-name"]');
        input.value = 'MacBook Pro';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        document.querySelector('[data-testid="passkey-add"]').click();

        for (let i = 0; i < 60; i++) {
          if ([...document.querySelectorAll('[data-testid="passkeys-list"] li')]
            .some((row) => row.textContent.includes('MacBook Pro'))) return;
          await new Promise((resolve) => setTimeout(resolve, 250));
        }
      })()
    `,
    wait: 1200,
    // The workbench database outlives this run, so the row goes again.
    cleanup: `
      (async () => {
        window.confirm = () => true;
        document.querySelector('[data-testid="passkey-remove"]')?.click();
        for (let i = 0; i < 40; i++) {
          if (! document.querySelector('[data-testid="passkeys-list"]')) return;
          await new Promise((resolve) => setTimeout(resolve, 250));
        }
      })()
    `,
  },

  // The landing page: whole screens of the admin as an application ships it —
  // sidebar, top bar and all — rather than one component on a preview canvas.
  // A visitor deciding whether to use this needs to see what they will get.
  ...[
    ['landing-dashboard', 'zoned/admin'],
    ['landing-invoices', 'routed/invoices'],
    ['landing-invoice-form', 'routed/invoices/create'],
    ['landing-invoice-view', 'routed/invoices/1'],
    ['landing-users', 'routed/users'],
    ['landing-roles', 'routed/roles'],
    ['landing-profile', 'routed/users/profile'],
    ['landing-audit', 'routed/audit-log/1'],
    ['landing-notifications', 'routed/notifications'],
    ['landing-settings', 'routed/settings'],
    ['landing-media', 'routed/media'],
    ['landing-tenants', 'tenants/acme/members'],
  ].map(([slug, path]) => ({ slug, path, fullPage: true, viewport: { width: 1440, height: 900 } })),
  // The same dashboard in the dark scheme — the theme follows the system unless
  // the person picks one, so this is what a dark-mode visitor gets unasked.
  {
    slug: 'landing-dashboard-dark',
    path: 'zoned/admin',
    fullPage: true,
    viewport: { width: 1440, height: 900 },
    colorScheme: 'dark',
  },
  {
    slug: 'landing-gestures',
    path: 'table-selection-gestures',
    fullPage: true,
    viewport: { width: 1440, height: 900 },
    // A range picked with the keyboard (Shift+ArrowDown from row 2), then the
    // row menu opened on it: the two gestures a mouse-only table cannot offer.
    action: `
      (async () => {
        const rows = () => [...document.querySelectorAll('tbody tr')];
        const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
        rows()[1].querySelector('td').click();
        await pause(400);
        for (let i = 1; i < 5; i++) {
          rows()[i].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', shiftKey: true, bubbles: true, cancelable: true }));
          await pause(250);
        }
        await pause(600);
        const cell = rows()[4].querySelectorAll('td')[2];
        const box = cell.getBoundingClientRect();
        cell.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: box.x + 24, clientY: box.y + box.height / 2, button: 2 }));
      })()
    `,
    wait: 900,
  },
  {
    slug: 'landing-inline-edit',
    path: 'table-inactive-rows',
    fullPage: true,
    viewport: { width: 1440, height: 760 },
  },
];

// Optionally capture only a subset, e.g. ONLY=table-subrows,table-summary
const onlySlugs = (process.env.ONLY ?? '').split(',').map((s) => s.trim()).filter(Boolean);
const activeCaptures = onlySlugs.length > 0
  ? captures.filter((capture) => onlySlugs.includes(capture.slug))
  : captures;

await mkdir(outputDir, { recursive: true });

const userDataDir = join(tmpdir(), `wire-docs-chrome-${Date.now()}`);
const chrome = spawn(chromeBin, [
  '--headless=new',
  '--disable-gpu',
  '--no-first-run',
  '--no-default-browser-check',
  '--hide-scrollbars',
  `--remote-debugging-port=${devtoolsPort}`,
  `--user-data-dir=${userDataDir}`,
  'about:blank',
], { stdio: ['ignore', 'ignore', 'pipe'] });

// Keep Chrome's own output so a failed launch can be diagnosed instead of
// surfacing only an opaque "endpoint did not become available" timeout.
let chromeOutput = '';
let chromeExit = null;
chrome.stderr?.on('data', (chunk) => { chromeOutput += chunk.toString(); });
chrome.on('error', (err) => { chromeExit = { error: err }; });
chrome.on('exit', (code, signal) => { chromeExit = chromeExit ?? { code, signal }; });

let cdp;
try {
  const wsUrl = await waitForDevtools(devtoolsPort, {
    getExit: () => chromeExit,
    getOutput: () => chromeOutput,
  });
  cdp = await connect(wsUrl);

  const { targetId } = await cdp.send('Target.createTarget', { url: 'about:blank' });
  const { sessionId } = await cdp.send('Target.attachToTarget', { targetId, flatten: true });
  const page = (method, params) => cdp.send(method, params, sessionId);

  await page('Page.enable');
  await page('Runtime.enable');

  // The calendars name months and days through Intl with the browser's own
  // locale, and a headless Chrome takes the machine's: pin English, so the
  // names match the English labels round them.
  await page('Emulation.setLocaleOverride', { locale: 'en-US' });

  // Every preview on the site is a light one, and the panel follows the
  // browser's preference before anything else — so pin it rather than inherit
  // whatever headless Chrome defaults to this month. Two captures came back dark
  // in the same run that produced light ones, which is the whole argument.
  await page('Emulation.setEmulatedMedia', {
    features: [{ name: 'prefers-color-scheme', value: 'light' }],
  });

  // Chrome allows one virtual authenticator per browser: add it once.
  let webauthnReady = false;

  for (const capture of activeCaptures) {
    // Light and dark, so the docs can follow their own theme switch. A capture
    // pinned to one scheme (a dark-mode screenshot on purpose) is shot once.
    const schemes = capture.colorScheme ? [capture.colorScheme] : capture.dark === false ? ['light'] : ['light', 'dark'];

    for (const scheme of schemes) {
      const outSlug = scheme === 'dark' && !capture.colorScheme ? `${capture.slug}-dark` : capture.slug;

      const url = capture.url ?? `${previewBase}/${capture.path}`;
      const selector = capture.selector ?? '[data-preview-root]';

      // Per-capture viewport (fixed-corner content needs a tighter frame).
      const viewport = capture.viewport ?? { width: 1600, height: 1600 };

      // Light unless the capture asks otherwise; set every time, so a dark capture
      // does not leave the next one dark.
      await page('Emulation.setEmulatedMedia', {
        features: [{ name: 'prefers-color-scheme', value: scheme }],
      });
      await page('Emulation.setDeviceMetricsOverride', {
        width: viewport.width, height: viewport.height, deviceScaleFactor: 2, mobile: false,
      });

      // A software authenticator behind `navigator.credentials`, with presence and
      // verification simulated — the only way a passkey ceremony completes in a
      // browser nobody is sitting at.
      if (capture.webauthn && !webauthnReady) {
        webauthnReady = true;
        await page('WebAuthn.enable', { enableUI: false });
        await page('WebAuthn.addVirtualAuthenticator', {
          options: {
            protocol: 'ctap2',
            transport: 'internal',
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
            automaticPresenceSimulation: true,
          },
        });
      }

      if (capture.cookies) {
        await page('Network.enable');
        for (const cookie of capture.cookies) {
          await page('Network.setCookie', { ...cookie, url: new URL(url).origin, path: '/' });
        }
      }

      await page('Page.navigate', { url });
      await waitForLoad(cdp, sessionId);
      await sleep(2200);

      // The docs draw their own frame round a shot: flatten the workbench's
      // gradient card to the docs' surface colour, and put the page in the
      // scheme being shot — the components read the .dark class, not the media query.
      await page('Runtime.evaluate', {
        expression: `(() => {
          if (${JSON.stringify(scheme)} === 'dark') document.documentElement.classList.add('dark');
          if (!document.querySelector('[data-preview-root]')) return;
          const bg = ${JSON.stringify(scheme)} === 'dark' ? '#18181b' : '#f6f7f9';
          const style = document.createElement('style');
          style.textContent = \`
            html, body, body > div { background: \${bg} !important; }
            [data-preview-root] { background: \${bg} !important; border-color: transparent !important; box-shadow: none !important; border-radius: 0 !important; }
            [data-preview-root] > [data-preview-focus] { background: transparent !important; border-color: transparent !important; box-shadow: none !important; }
            [data-preview-chrome] { display: none !important; }
          \`;
          document.head.appendChild(style);
        })()`,
      });

      // Components fade their colours (transition-all): let the switch land.
      await sleep(700);

      // Optional pre-capture interaction (e.g. fire toasts before the shot).
      if (capture.action) {
        await page('Runtime.evaluate', { expression: capture.action, awaitPromise: true });
        await sleep(capture.wait ?? 900);
      }

      // A pointer held mid-drag over CDP: a drag list answers real pointer
      // events only. Pressed on `from`, moved in steps to `to` (shifted `dx`
      // sideways, `toFraction` down its height), photographed, then released
      // where it started, so the drop is no move at all.
      let heldAt = null;
      if (capture.drag) {
        const centre = async (expr) => (await page('Runtime.evaluate', {
          expression: `(() => { const r = (${expr}).getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2, top: r.top, h: r.height }; })()`,
          returnByValue: true,
        })).result.value;
        const from = await centre(capture.drag.from);
        const to = await centre(capture.drag.to);
        const target = { x: from.x + (capture.drag.dx ?? 0), y: to.top + to.h * (capture.drag.toFraction ?? 0.5) };
        await page('Input.dispatchMouseEvent', { type: 'mousePressed', x: from.x, y: from.y, button: 'left', clickCount: 1 });
        for (let i = 1; i <= 12; i++) {
          await page('Input.dispatchMouseEvent', {
            type: 'mouseMoved', button: 'left', buttons: 1,
            x: from.x + ((target.x - from.x) * i) / 12,
            y: from.y + ((target.y - from.y) * i) / 12,
          });
          await sleep(40);
        }
        await sleep(300);
        heldAt = from;
      }

      // Full-page captures skip the element clip (content lives in fixed corners).
      if (capture.fullPage) {
        const { data } = await page('Page.captureScreenshot', {
          format: 'png',
          captureBeyondViewport: true,
          clip: { x: 0, y: 0, width: viewport.width, height: viewport.height, scale: 1 },
        });
        await writeFile(new URL(`${outSlug}.png`, outputDir), Buffer.from(data, 'base64'));
        console.log(`captured ${outSlug}`);
        continue;
      }

      const { result } = await page('Runtime.evaluate', {
        expression: `(() => {
          const el = document.querySelector(${JSON.stringify(selector)});
          if (!el) return null;
          // Some preview frames are a fixed 800px tall; let the frame take the
          // height of what it holds, so the shot carries no empty band.
          if (${JSON.stringify(Boolean(capture.fit))}) el.style.height = 'auto';
          el.scrollIntoView();
          // An open panel (a picker, a dropdown) hangs outside the frame: grow
          // the clip to take it in, so the shot shows what the field opens.
          const rects = [el, ...${JSON.stringify(capture.alsoInclude ?? [])}
            .map((s) => document.querySelector(s))
            .filter((n) => n && n.offsetParent !== null)
            // The floating panel the match sits in, not just the match itself.
            .map((n) => {
              for (let p = n; p && p !== el; p = p.parentElement) {
                if (['absolute', 'fixed'].includes(getComputedStyle(p).position) && p.offsetHeight > 120) return p;
              }
              return n;
            })]
            .map((n) => n.getBoundingClientRect());
          // A panel that hangs past the frame gets the same margin the frame
          // gives its own content, on every side, so it never meets the edge.
          const margin = rects.length > 1 ? 32 : 0;
          const left = Math.min(...rects.map((b) => b.left)) - margin;
          const top = Math.min(...rects.map((b) => b.top));
          const r = {
            x: left,
            y: top,
            width: Math.max(...rects.map((b) => b.right)) + margin - left,
            height: Math.max(...rects.map((b) => b.bottom)) + margin - top,
          };

          // Page coordinates, not viewport ones: the screenshot clips against the
          // document (captureBeyondViewport), so a target that had to be scrolled
          // to — a card half-way down a profile page — was photographed one
          // scroll-offset above itself, which read as a clipping bug in the card.
          return JSON.stringify({
            x: r.x + window.scrollX,
            y: r.y + window.scrollY,
            width: r.width,
            height: r.height,
          });
        })()`,
        returnByValue: true,
      });

      if (!result?.value) {
        throw new Error(`Unable to find ${selector} for ${capture.path}.`);
      }

      const rect = JSON.parse(result.value);
      const pad = capture.pad ?? 0;
      const { data } = await page('Page.captureScreenshot', {
        format: 'png',
        captureBeyondViewport: true,
        clip: {
          x: Math.max(0, rect.x - pad),
          y: Math.max(0, rect.y - pad),
          width: Math.ceil(rect.width + pad * 2),
          height: Math.ceil(rect.height + pad * 2),
          scale: 1,
        },
      });

      await writeFile(new URL(`${outSlug}.png`, outputDir), Buffer.from(data, 'base64'));
      console.log(`captured ${outSlug}`);

      if (heldAt) {
        for (let i = 1; i <= 6; i++) {
          await page('Input.dispatchMouseEvent', { type: 'mouseMoved', button: 'left', buttons: 1, x: heldAt.x, y: heldAt.y });
          await sleep(40);
        }
        await page('Input.dispatchMouseEvent', { type: 'mouseReleased', x: heldAt.x, y: heldAt.y, button: 'left', clickCount: 1 });
        await sleep(600);
      }

      // Put back whatever the capture wrote. The preview server's database is not
      // rebuilt between runs, so a capture that only ever adds rows documents a
      // longer list every time it is refreshed.
      if (capture.clearCookies) {
        await page('Network.enable');
        await page('Network.clearBrowserCookies');
      }

      if (capture.cleanup) {
        await page('Runtime.evaluate', { expression: capture.cleanup, awaitPromise: true });
        await sleep(600);
      }
    }
  }
} finally {
  cdp?.close();
  chrome.kill('SIGTERM');
  await rm(userDataDir, { recursive: true, force: true }).catch(() => {});
}

console.log('Captured preview screenshots into docs-site/assets/previews');

/* ---------- CDP helpers ---------- */

async function waitForDevtools(port, hooks = {}) {
  const { getExit = () => null, getOutput = () => '' } = hooks;
  for (let i = 0; i < 60; i++) {
    // Fail fast (with the real reason) if Chrome died instead of listening.
    const exit = getExit();
    if (exit) {
      const detail = exit.error
        ? `spawn error: ${exit.error.message}`
        : `exited early (code ${exit.code}, signal ${exit.signal})`;
      throw new Error(
        `Chrome ${detail}. Check CHROME_BIN (${chromeBin}).`
        + (getOutput().trim() ? `\nChrome output:\n${getOutput().trim()}` : ''),
      );
    }
    try {
      const res = await fetch(`http://127.0.0.1:${port}/json/version`);
      const json = await res.json();
      if (json.webSocketDebuggerUrl) return json.webSocketDebuggerUrl;
    } catch {}
    await sleep(250);
  }
  throw new Error(
    `Chrome DevTools endpoint did not become available on port ${port} after 15s.`
    + ' Another process may be holding the port, or the machine is under load'
    + ` (set CHROME_PORT to a free port).`
    + (getOutput().trim() ? `\nChrome output:\n${getOutput().trim()}` : ''),
  );
}

function connect(wsUrl) {
  return new Promise((resolve, reject) => {
    const ws = new WebSocket(wsUrl);
    const pending = new Map();
    let nextId = 1;
    const listeners = [];

    ws.addEventListener('open', () => resolve({
      send(method, params = {}, sessionId) {
        const id = nextId++;
        const message = { id, method, params };
        if (sessionId) message.sessionId = sessionId;
        return new Promise((res, rej) => {
          pending.set(id, { res, rej });
          ws.send(JSON.stringify(message));
        });
      },
      on(fn) { listeners.push(fn); },
      close() { ws.close(); },
    }));

    ws.addEventListener('error', (err) => reject(err));
    ws.addEventListener('message', (event) => {
      const msg = JSON.parse(event.data);
      if (msg.id && pending.has(msg.id)) {
        const { res, rej } = pending.get(msg.id);
        pending.delete(msg.id);
        msg.error ? rej(new Error(msg.error.message)) : res(msg.result);
      } else {
        listeners.forEach((fn) => fn(msg));
      }
    });
  });
}

function waitForLoad(cdp, sessionId) {
  return new Promise((resolve) => {
    const timer = setTimeout(resolve, 8000);
    cdp.on((msg) => {
      if (msg.method === 'Page.loadEventFired' && msg.sessionId === sessionId) {
        clearTimeout(timer);
        resolve();
      }
    });
  });
}
