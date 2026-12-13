import { openPage, checker } from './lib/cdp.mjs';

/*
 * A picture's focal point — set by a click, by the keyboard and by two numbers.
 *
 * Pest asserts what saving a point does to the row and to the crops
 * (packages/module-media/tests/Feature/MediaFocalPointAvifTest.php). What only a
 * browser can answer is the half that is Alpine:
 *
 *   - a click on the picture lands where it was made. The point is computed from
 *     the click's position inside the button laid over the image, and a wrong
 *     rectangle — the panel's, the image's natural size — still produces two
 *     numbers between 0 and 1, just not the ones under the pointer.
 *   - the marker follows, and the numbers follow, before anything is saved.
 *   - the arrow keys move the point, because a control you can only click is a
 *     control a keyboard cannot reach.
 *   - what was saved is what the panel shows when it is opened again: the pair
 *     is entangled, and an entangle that never reaches the server looks exactly
 *     like one that does until the page is reloaded.
 *   - the picker offers it too, from a button on every picture.
 */

const base = process.env.PREVIEW_BASE ?? `${process.env.PREVIEW_ORIGIN ?? 'http://127.0.0.1:8085'}/previews`;
const { check, finish } = checker();

const page_ = await openPage({ url: `${base}/routed/media`, shotPrefix: 'media-focal', width: 1300, height: 1000 });
const { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close } = page_;

const value = (axis) => eval_(`Number(document.querySelector('[data-testid="media-focal-${axis}"]')?.value)`);
const near = (a, b) => Math.abs(a - b) < 0.02;

/** Open the details panel on the first tile that is a picture. */
const openFirstPicture = async () => {
  await eval_(`
    (() => {
      const tile = [...document.querySelectorAll('[data-testid="media-tile"]')]
        .find((li) => li.querySelector('[data-testid="media-open"] img'));
      tile?.querySelector('[data-testid="media-open"]').click();
      return !! tile;
    })()
  `);

  return waitFor(`(() => {
    const img = document.querySelector('[data-testid="media-focal"] img');
    return !! img && img.complete && img.naturalWidth > 0;
  })()`, 10000);
};

/** A real mouse click — the event Alpine reads `clientX` from — at a fraction of an element. */
const clickAt = async (selector, fx, fy) => {
  const rect = await eval_(`(() => {
    const r = document.querySelector(${JSON.stringify(selector)}).getBoundingClientRect();
    return { x: r.left, y: r.top, w: r.width, h: r.height };
  })()`);
  const x = rect.x + rect.w * fx;
  const y = rect.y + rect.h * fy;

  await page('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 1 });
  await page('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 1 });
};

try {
  await waitFor(`!! window.Alpine && !! document.querySelector('[data-testid="media-tile"]')`, 10000);

  // ── 1. The panel carries the control ─────────────────────────────────────
  check('the details panel of a picture offers its focal point', await openFirstPicture());

  // ── 2. A click lands where it was made ───────────────────────────────────
  await clickAt('[data-testid="media-focal-target"]', 0.25, 0.75);
  await waitFor(`Number(document.querySelector('[data-testid="media-focal-x"]')?.value) > 0`, 4000);

  const [x1, y1] = [await value('x'), await value('y')];
  check('a click sets the point under the pointer', near(x1, 0.25) && near(y1, 0.75), `${x1}, ${y1}`);

  check('and the marker is drawn there', await eval_(`
    (() => {
      const marker = document.querySelector('[data-testid="media-focal-marker"]');
      const box = document.querySelector('[data-testid="media-focal-target"]').getBoundingClientRect();
      const m = marker.getBoundingClientRect();
      const cx = (m.left + m.width / 2 - box.left) / box.width;
      return getComputedStyle(marker).display !== 'none' && Math.abs(cx - 0.25) < 0.03;
    })()
  `));
  await shot('01-clicked');

  // ── 3. The keyboard moves it ─────────────────────────────────────────────
  await eval_(`document.querySelector('[data-testid="media-focal-target"]').focus()`);
  await page('Input.dispatchKeyEvent', { type: 'keyDown', key: 'ArrowRight', code: 'ArrowRight', windowsVirtualKeyCode: 39 });
  await page('Input.dispatchKeyEvent', { type: 'keyUp', key: 'ArrowRight', code: 'ArrowRight', windowsVirtualKeyCode: 39 });
  await waitFor(`Number(document.querySelector('[data-testid="media-focal-x"]')?.value) > 0.28`, 4000);

  check('the right arrow moves the point a twentieth across', near(await value('x'), 0.3), String(await value('x')));
  check('and Enter on the focused picture is not read as a click at its corner', await (async () => {
    await page('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13, text: '\r' });
    await page('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });
    return near(await value('x'), 0.3) && near(await value('y'), 0.75);
  })());

  // ── 4. Saved is what comes back ──────────────────────────────────────────
  await eval_(`document.querySelector('[data-testid="media-focal-save"]').click()`);
  await waitFor(`document.body.innerText.includes('Focal point saved') || document.body.innerText.includes('Ohnisko uloženo')`, 8000);

  await eval_(`window.location.reload()`);
  await waitFor(`!! window.Alpine && !! document.querySelector('[data-testid="media-tile"]')`, 10000);
  await openFirstPicture();

  const [x2, y2] = [await value('x'), await value('y')];
  check('the saved point is what the panel opens on', near(x2, 0.3) && near(y2, 0.75), `${x2}, ${y2}`);
  await shot('02-reopened');

  // ── 5. The picker offers it ──────────────────────────────────────────────
  const hasPicker = await eval_(`!! document.querySelector('[data-testid="media-picker"]')`);

  if (hasPicker) {
    await eval_(`window.dispatchEvent(new CustomEvent('wire-media-picker:open', { cancelable: true, detail: { token: 'focal', accepts: 'image/' } }))`);
    await waitFor(`!! document.querySelector('[data-testid="media-picker"] [data-testid="media-focal-open"]')`, 10000);

    await eval_(`document.querySelector('[data-testid="media-picker"] [data-testid="media-focal-open"]').click()`);
    check('the picker opens the focal point of a picture', !! await waitFor(`(() => {
      const img = document.querySelector('[data-testid="media-focal-panel"] img');
      return !! img && img.complete && img.naturalWidth > 0;
    })()`, 10000));
    await shot('03-picker');
  } else {
    check('the page mounts the picker', false, 'no [data-testid="media-picker"] on the library page');
  }

  console.log(`Screenshots: ${shotDir}`);
} finally {
  await close();
}

finish({ consoleErrors, badResponses, shotDir });
