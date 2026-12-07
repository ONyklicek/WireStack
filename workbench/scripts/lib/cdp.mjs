import { spawn } from 'node:child_process';
import { setTimeout as sleep } from 'node:timers/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { mkdir, rm, writeFile } from 'node:fs/promises';

/*
 * Shared CDP plumbing for the workbench drivers.
 *
 * Every driver used to carry its own copy of this — launch headless Chrome,
 * speak DevTools over a WebSocket, collect console errors and 4xx/5xx, take
 * screenshots, print a summary. The 50-odd existing drivers still do; new ones
 * import it from here instead, so the harness has one place to fix.
 *
 * What stays with each driver is the part worth reading: the checks.
 */

export { sleep };

/**
 * Wait for a condition instead of guessing how long it takes.
 *
 * A driver that does its work and then `sleep(1600)` is asserting a *timing*,
 * not a behaviour: it passes on an idle machine and fails in a sweep, where 74
 * Chromes have taken turns on one PHP dev server. That failure is
 * indistinguishable from a real one — same FAIL line, same exit code — so the
 * gate stops meaning anything.
 *
 * Polling removes the guess from both ends: a fast machine continues as soon as
 * the condition holds (usually well inside one sleep), and a slow one waits as
 * long as it needs. A timeout still reports FAIL, because after this long the
 * condition genuinely is not true.
 *
 * `probe` returns whatever it likes; the poll stops on the first truthy value
 * and hands it back, so a probe can return the state it was checking:
 *
 *     const rows = await until(() => eval_('document.querySelectorAll("tr").length'))
 *
 * Two traps, both of which have bitten:
 *
 *  - **wait for the thing to CHANGE, not for the state you are about to
 *    assert.** Polling "the focus is inside the trap" before reading it passes
 *    instantly if the focus never moved — which is the bug the check exists to
 *    catch. Poll `activeElement !== before` instead.
 *  - a wait that falls short rarely reports itself as a wait. The page is in the
 *    wrong state, the next line indexes into an empty collection, and the driver
 *    dies with every remaining check unrun — which the sweep reports as "aborted
 *    after N check(s)", not as a timing problem.
 *
 * About 230 blind sleeps still sit directly before a check in the older drivers.
 * They are converted as they bite rather than in one sweep: what to wait *for*
 * is per-driver semantics, and a mechanical rewrite would quietly assert the
 * wrong thing.
 *
 * **This is not a substitute for the anti-throttling flags above.** Alpine's
 * enter/leave transitions run on requestAnimationFrame, which headless Chrome
 * barely schedules for a backgrounded window — evaluating from CDP wakes the JS
 * thread but does not make rAF tick. Polling fixes *when we look*; the flags
 * fix *whether the page runs at all*.
 */
export async function until(probe, { timeout = 10000, interval = 100 } = {}) {
  const deadline = Date.now() + timeout;
  let last;

  for (;;) {
    last = await probe();

    if (last) return last;
    if (Date.now() >= deadline) return last;

    await sleep(interval);
  }
}

/**
 * Boot a page and hand back everything a driver needs to drive it.
 *
 * Honours CHROME_PORT (the sweep gives each driver its own DevTools port —
 * sharing one means the second Chrome silently attaches to the first), CHROME_BIN
 * and SHOT_DIR.
 */
/**
 * @param {object} o
 * @param {string} [o.preload] JS evaluated in every new document BEFORE the page's
 *   own scripts run. The hook for standing something in that the page reads at
 *   init — `window.Echo` is the one this exists for: the socket belongs to the
 *   application, so what a driver can verify is the bridge to it.
 */
export async function openPage({ url, shotPrefix, width = 1200, height = 1200, mobile = false, settle = 3000, preload = null, showScrollbars = false }) {
  const chromeBin = process.env.CHROME_BIN
    ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
  const devtoolsPort = Number(process.env.CHROME_PORT ?? 9335);
  const shotDir = process.env.SHOT_DIR ?? join(tmpdir(), `wire-${shotPrefix}-shots`);
  await mkdir(shotDir, { recursive: true });

  // The profile and the process are per attempt: a Chrome that never brought its
  // DevTools endpoint up is killed and started once more on a fresh profile
  // (see launchChrome()).
  const chromeArgs = (dir) => [
    '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
    // Off by default because a scrollbar is 15px of the screenshot every visual
    // driver would otherwise have to allow for. `showScrollbars: true` is for the
    // one thing this flag makes untestable: whether a scrollbar is drawn at all.
    // With it Chrome reports no scrollbar anywhere — every element measures a zero
    // gutter, styled or not — so a check over `::-webkit-scrollbar` written against
    // the default flags passes on a rule that was never applied.
    ...(showScrollbars ? [] : ['--hide-scrollbars']),
    // Headless Chrome backgrounds a window it never shows and throttles the renderer.
    // Without these, requestAnimationFrame barely runs: an Alpine enter/leave
    // transition never finishes, so a modal that has already been told to close sits
    // there with `show: false` and `display: block` and the driver reports a bug that
    // does not exist. Waking the JS thread (a CDP evaluate, i.e. polling) does NOT
    // cover this — rAF needs the flags.
    '--disable-background-timer-throttling', '--disable-backgrounding-occluded-windows',
    '--disable-renderer-backgrounding',
    `--remote-debugging-port=${devtoolsPort}`,
    `--user-data-dir=${dir}`, 'about:blank',
  ];

  let chrome;
  let userDataDir;

  const consoleErrors = [];
  const badResponses = [];

  // A failure from here until the page is handed back leaves no `close()` for
  // the caller to reach, and a live Chrome child keeps Node running for ever —
  // on CI that is a job that hangs until the runner's six-hour limit instead
  // of failing in seconds. So the browser goes down with the error.
  let cdp;
  const abandon = async (error) => {
    cdp?.close();
    chrome?.kill('SIGTERM');
    if (userDataDir) await rm(userDataDir, { recursive: true, force: true }).catch(() => {});
    throw error;
  };

  let sessionId;
  try {
    let wsUrl;
    ({ chrome, userDataDir, wsUrl } = await launchChrome(chromeBin, chromeArgs, devtoolsPort, shotPrefix));
    cdp = await connect(wsUrl);
    const { targetId } = await cdp.send('Target.createTarget', { url: 'about:blank' });
    ({ sessionId } = await cdp.send('Target.attachToTarget', { targetId, flatten: true }));
  } catch (error) {
    await abandon(error);
  }
  const page = (method, params) => cdp.send(method, params, sessionId);

  const eval_ = async (expression) => {
    const { result, exceptionDetails } = await page('Runtime.evaluate', {
      expression, returnByValue: true, awaitPromise: true,
    });
    if (exceptionDetails) throw new Error(exceptionDetails.exception?.description ?? 'JS error');
    return result?.value;
  };

  const shot = async (name) => {
    const { data } = await page('Page.captureScreenshot', { format: 'png' });
    await writeFile(join(shotDir, `${name}.png`), Buffer.from(data, 'base64'));
  };

  cdp.on((msg) => {
    if (msg.method === 'Runtime.exceptionThrown') {
      const details = msg.params?.exceptionDetails;
      consoleErrors.push(describeRemote(details?.exception, details?.text ?? 'exception'));
    }
    if (msg.method === 'Runtime.consoleAPICalled' && msg.params?.type === 'error') {
      consoleErrors.push((msg.params.args ?? []).map((a) => describeRemote(a, '')).join(' '));
    }
    if (msg.method === 'Network.responseReceived') {
      const status = msg.params?.response?.status;
      if (status >= 400) badResponses.push(`${status} ${msg.params.response.url}`);
    }
  });

  try {
    await page('Page.enable');
    await page('Runtime.enable');
    await page('Network.enable');
    await page('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
    if (preload) await page('Page.addScriptToEvaluateOnNewDocument', { source: preload });
    await page('Page.navigate', { url });
  } catch (error) {
    await abandon(error);
  }
  await sleep(settle);

  const close = async () => {
    cdp?.close();
    chrome.kill('SIGTERM');
    await rm(userDataDir, { recursive: true, force: true }).catch(() => {});
  };

  /**
   * Poll a JS expression in the page until it is truthy.
   *
   * The ergonomic half of {@see until}: what a driver almost always waits on is
   * something the page can answer for itself — a row count, a class, an open
   * panel, a request having landed.
   *
   *     await waitFor('document.querySelectorAll("tbody tr").length === 3')
   */
  const waitFor = (expression, options) => until(() => eval_(expression), options);

  /** Listen to the page's CDP events (`Page.javascriptDialogOpening`, `Fetch.requestPaused`, …). */
  const on = (fn) => cdp.on((msg) => { if (! msg.sessionId || msg.sessionId === sessionId) fn(msg); });

  return { page, eval_, waitFor, shot, shotDir, consoleErrors, badResponses, close, on };
}

/** A check recorder that prints as it goes and can report the verdict. */
export function checker() {
  const results = [];

  const check = (name, ok, detail = '') => {
    results.push({ name, ok, detail });
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail ? ` — ${detail}` : ''}`);
  };

  /**
   * Print the summary the sweep greps for, and set the exit code.
   *
   * Always asserts a clean console and no 419: a driver that renders the right
   * markup over a broken Livewire roundtrip has not verified anything.
   */
  const finish = ({ consoleErrors = [], badResponses = [], shotDir } = {}) => {
    check('no 419 on any roundtrip', ! badResponses.some((r) => r.startsWith('419')), badResponses.join('; ') || 'none');
    check('no console/runtime errors', consoleErrors.length === 0, consoleErrors.slice(0, 3).join(' | '));

    console.log(`\nSummary: ${results.filter((r) => r.ok).length}/${results.length} checks passed`);
    if (shotDir) console.log(`Screenshots: ${shotDir}`);
    if (badResponses.length) console.log(`Non-2xx responses: ${badResponses.join('; ')}`);
    if (results.some((r) => ! r.ok)) process.exitCode = 1;
  };

  return { check, finish, results };
}

/*
 * Start Chrome and wait for its DevTools endpoint, twice if need be.
 *
 * On a CI runner a cold Chrome now and then never brings the endpoint up: three
 * jobs on one day failed with nothing but "DevTools endpoint never came up",
 * each in a different workflow, each green on a rerun. So a launch that dies,
 * or stays silent for 30s, is killed and started once more on a fresh profile;
 * and when the second one fails too, the error carries what Chrome said on
 * stderr and how it exited, which the old one threw away.
 */
async function launchChrome(chromeBin, chromeArgs, port, shotPrefix, attempts = 2) {
  let last;

  for (let attempt = 1; attempt <= attempts; attempt++) {
    const userDataDir = join(tmpdir(), `wire-${shotPrefix}-${Date.now()}-${attempt}`);
    const chrome = spawn(chromeBin, chromeArgs(userDataDir), { stdio: ['ignore', 'ignore', 'pipe'] });

    // The tail of stderr, for the error only; Chrome writes a line or two on
    // every start, so the pipe is drained whether or not anyone reads it.
    let stderr = '';
    chrome.stderr.on('data', (chunk) => { stderr = (stderr + chunk).slice(-2000); });
    let exited = null;
    chrome.on('exit', (code, signal) => { exited = signal ?? `code ${code}`; });
    chrome.on('error', (error) => { exited = error.message; });

    try {
      const wsUrl = await waitForDevtools(port, () => exited);
      chrome.stderr.removeAllListeners('data');
      chrome.stderr.resume();
      return { chrome, userDataDir, wsUrl };
    } catch (error) {
      chrome.kill('SIGKILL');
      await rm(userDataDir, { recursive: true, force: true }).catch(() => {});
      last = new Error(`${error.message} (attempt ${attempt} of ${attempts}${exited ? `, Chrome exited: ${exited}` : ''})`
        + (stderr.trim() ? `\nChrome stderr:\n${stderr.trim()}` : ''));
      if (attempt < attempts) console.error(`NOTE  ${last.message.split('\n')[0]}; starting Chrome again`);
    }
  }

  throw last;
}

/*
 * A thrown or logged value, as text. An Error has a description worth reading;
 * a plain object (a promise rejected with `{ status: null, … }`, which is what
 * Livewire rejects a cancelled request's action with) describes itself only as
 * "Object", which told nobody anything when time-picker went red in CI. Its
 * preview carries the properties.
 */
function describeRemote(remote, fallback) {
  if (! remote) return fallback;
  if (remote.value !== undefined) return typeof remote.value === 'string' ? remote.value : JSON.stringify(remote.value);
  if (remote.subtype !== 'error' && remote.preview?.properties) {
    const props = remote.preview.properties.map((p) => `${p.name}: ${p.value}`).join(', ');
    return `${remote.description ?? remote.className ?? 'Object'} { ${props}${remote.preview.overflow ? ', …' : ''} }`;
  }
  return remote.description ?? fallback;
}

async function waitForDevtools(port, exited = () => null) {
  for (let i = 0; i < 120; i++) {
    if (exited()) throw new Error('DevTools endpoint never came up');
    try {
      const res = await fetch(`http://127.0.0.1:${port}/json/version`);
      const json = await res.json();
      if (json.webSocketDebuggerUrl) return json.webSocketDebuggerUrl;
    } catch {}
    await sleep(250);
  }
  throw new Error('DevTools endpoint never came up');
}

function connect(wsUrl) {
  return new Promise((resolve, reject) => {
    const ws = new WebSocket(wsUrl);
    const pending = new Map();
    const listeners = [];
    let nextId = 1;
    ws.addEventListener('open', () => resolve({
      send(method, params = {}, sessionId) {
        const id = nextId++;
        return new Promise((res, rej) => {
          pending.set(id, { res, rej });
          ws.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }));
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
