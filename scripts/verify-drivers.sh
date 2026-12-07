#!/usr/bin/env bash

# Run every CDP driver in workbench/scripts against one preview server.
#
# The drivers are the only gate over Alpine/Livewire behaviour — Pest sees the
# markup, not what the browser does with it — but each one boots its own Chrome
# and expects a server already running, so running "all of them" was a manual
# chore. This does the boring part: one server, sequential runs, a summary.
#
# Each driver gets its own DevTools port here (CHROME_PORT), because their own
# defaults collide — eight of them ask for 9337 — and a collision does not fail
# loudly: the second Chrome cannot bind, the driver connects to the FIRST one,
# and hangs on a page that will never be what it expects. The previous fix for
# that was to pkill every headless Chrome before each driver, which traded a
# collision for a race and made whole sweeps report drivers as failed that had
# never run an assertion.
#
# Usage:
#   bash scripts/verify-drivers.sh              # all of them
#   bash scripts/verify-drivers.sh selection    # only those matching "selection"
#   PREVIEW_PORT=8086 bash scripts/verify-drivers.sh
#   CHROME_PORT_BASE=9700 bash scripts/verify-drivers.sh   # if 9600+ is busy
#   DRIVER_TIMEOUT=300 bash scripts/verify-drivers.sh
#   DRIVER_RESET_DB=0 bash scripts/verify-drivers.sh   # let one driver's writes reach the next
#   DRIVER_SHARD=2/4 bash scripts/verify-drivers.sh     # the second of four equal parts
#   DRIVER_RETRY_FAILED=1 bash scripts/verify-drivers.sh  # a red driver gets a second run (CI)
#
# Exit 0 = every driver passed; 1 = at least one failed.

set -uo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

PREVIEW_PORT="${PREVIEW_PORT:-8085}"

# The drivers hardcode 127.0.0.1:8085 as their FALLBACK origin, so a sweep on any
# other port has to tell them. It never did: PREVIEW_PORT moved the server and the
# 66 drivers kept talking to 8085, failing with "Alpine is not defined" and "not
# booted" — which reads exactly like a framework regression rather than a wrong
# port. Exporting the origin here is what makes the usage line above true.
#
# Per-driver PREVIEW_URL still wins over this, for driving one driver at an
# arbitrary URL.
export PREVIEW_ORIGIN="http://127.0.0.1:${PREVIEW_PORT}"
FILTER="${1:-}"

# DRIVER_SHARD=i/n runs every n-th driver starting at the i-th, so n jobs split a
# sweep between them; CI runs four. Counted over the drivers the filter left, in
# the order the files sort in, which every job sees the same way.
SHARD="${DRIVER_SHARD:-1/1}"
if [[ ! "$SHARD" =~ ^([0-9]+)/([0-9]+)$ ]] || (( BASH_REMATCH[1] < 1 || BASH_REMATCH[1] > BASH_REMATCH[2] )); then
    echo "DRIVER_SHARD must be i/n with 1 <= i <= n, not '${SHARD}'." >&2
    exit 1
fi
shard_index=$(( BASH_REMATCH[1] - 1 ))
shard_count=${BASH_REMATCH[2]}

drivers=()
matched=0
for f in workbench/scripts/verify-*.mjs; do
    name="$(basename "$f" .mjs)"
    name="${name#verify-}"
    if [[ -z "$FILTER" || "$name" == *"$FILTER"* ]]; then
        if (( matched % shard_count == shard_index )); then
            drivers+=("$f")
        fi
        matched=$((matched + 1))
    fi
done

if [[ ${#drivers[@]} -eq 0 ]]; then
    echo "No drivers match '${FILTER}'." >&2
    exit 1
fi

# Every driver starts from the database the sweep found, and the sweep leaves it
# that way. Drivers write: one reactivates the one deactivated user its fixture
# is, one renames a user, one re-addresses another. Each was right on its own and
# wrong after the others, so a sweep's verdict depended on the order the files
# sorted in, and a driver run twice failed the second time. The preview database
# is one SQLite file, so the reset is a copy. DRIVER_RESET_DB=0 keeps the writes,
# for following one driver's effect into the next. For the database exactly as
# seeded, `composer workbench:clean` first.
DATABASE="vendor/orchestra/testbench-core/laravel/database/database.sqlite"
SNAPSHOT=""
if [[ "${DRIVER_RESET_DB:-1}" == "1" && -f "$DATABASE" ]]; then
    SNAPSHOT="$(mktemp)"
    cp "$DATABASE" "$SNAPSHOT"
fi

restore_database() {
    [[ -n "$SNAPSHOT" ]] || return 0
    cp "$SNAPSHOT" "$DATABASE"
    rm -f "$DATABASE-wal" "$DATABASE-shm" "$DATABASE-journal"
}

SERVER_PID=""
cleanup() {
    if [[ -n "$SERVER_PID" ]] && kill -0 "$SERVER_PID" 2>/dev/null; then
        kill "$SERVER_PID" 2>/dev/null || true
        wait "$SERVER_PID" 2>/dev/null || true
    fi
    if [[ -n "$SNAPSHOT" ]]; then
        restore_database
        rm -f "$SNAPSHOT"
    fi
}
trap cleanup EXIT

server_up() {
    curl -fsS "http://127.0.0.1:${PREVIEW_PORT}/previews/forms-overview" >/dev/null 2>&1
}

# Make sure a preview server is answering, starting one if not.
#
# Checked before EVERY driver, not just once. `testbench serve` is a single
# process PHP dev server and it does fall over mid-sweep; when it did, the
# remaining 37 drivers all "failed" with Alpine never booting, because their
# pages were never served. One crash used to cost a whole sweep and read as 37
# separate regressions.
ensure_server() {
    server_up && return 0

    if [[ -n "$SERVER_PID" ]]; then
        echo "  ..   preview server stopped answering — restarting it"
        kill -9 "$SERVER_PID" 2>/dev/null
        wait "$SERVER_PID" 2>/dev/null
    fi

    vendor/bin/testbench serve --host=127.0.0.1 --port="$PREVIEW_PORT" >>/tmp/wire-verify-drivers.log 2>&1 &
    SERVER_PID="$!"
    server_restarts=$((server_restarts + 1))

    for _ in $(seq 1 40); do
        server_up && return 0
        sleep 1
    done

    return 1
}

server_restarts=0

if server_up; then
    echo "Using the preview server already on :${PREVIEW_PORT}"
else
    echo "Starting a preview server on :${PREVIEW_PORT}"
    if ! ensure_server; then
        echo "The preview server never came up — see /tmp/wire-verify-drivers.log" >&2
        exit 1
    fi
    server_restarts=0
fi

echo
pass=0
failed=()
flaky=()

# Whatever is listening on a TCP port, or nothing.
listeners_on() {
    lsof -ti "tcp:$1" -sTCP:LISTEN 2>/dev/null || true
}

# Make a DevTools port usable, or give up on it.
#
# A driver that was interrupted leaves its Chrome behind, and the next driver on
# that port does NOT fail loudly: its own Chrome cannot bind, so it connects to
# the SURVIVOR and then waits forever on a page that will never be what it
# expects. This used to be handled by pkill-ing every headless Chrome before each
# driver, which is a race by construction — it kills browsers belonging to a
# concurrent sweep, or to a driver someone is running by hand, and a sweep that
# is itself pkill-ed mid-run reports its remaining drivers as failures that never
# executed a single assertion.
#
# Kill only what holds this one port, then wait for the kernel to release it.
free_port() {
    local port="$1" pids

    pids="$(listeners_on "$port")"
    [[ -n "$pids" ]] && kill -9 $pids 2>/dev/null

    for _ in $(seq 1 20); do
        [[ -z "$(listeners_on "$port")" ]] && return 0
        sleep 0.25
    done

    return 1
}

run_driver() {
    # Runs one driver, sets: code, out. A hung driver must not hang the sweep;
    # hand-rolled rather than timeout(1), which macOS does not ship.
    local f="$1" port="$2" limit="${DRIVER_TIMEOUT:-180}" tmp driver_pid watchdog_pid

    tmp="$(mktemp)"
    CHROME_PORT="$port" node "$f" >"$tmp" 2>&1 &
    driver_pid=$!
    ( sleep "$limit"; kill -9 "$driver_pid" 2>/dev/null ) &
    watchdog_pid=$!
    wait "$driver_pid"
    code=$?
    kill "$watchdog_pid" 2>/dev/null
    wait "$watchdog_pid" 2>/dev/null
    out="$(cat "$tmp")"
    rm -f "$tmp"
    [[ $code -eq 137 ]] && out="${out}"$'\n'"DRIVER ERROR: killed after ${limit}s"

    # Leave nothing for the next driver to trip over.
    local pids
    pids="$(listeners_on "$port")"
    [[ -n "$pids" ]] && kill -9 $pids 2>/dev/null

    return 0
}

# The drivers' own defaults collide — eight of them ask for 9337 — so give each
# one a port of its own for the length of the sweep instead. They all honour
# CHROME_PORT.
port_base="${CHROME_PORT_BASE:-9600}"
index=0

for f in "${drivers[@]}"; do
    name="$(basename "$f" .mjs)"
    name="${name#verify-}"
    port=$((port_base + index))
    index=$((index + 1))

    if ! ensure_server; then
        printf "  FAIL  %-26s %s\n" "$name" "preview server would not come back up"
        failed+=("$name")
        continue
    fi

    if ! free_port "$port"; then
        printf "  FAIL  %-26s %s\n" "$name" "port ${port} never freed"
        failed+=("$name")
        continue
    fi

    restore_database
    run_driver "$f" "$port"

    # Retry once, on a fresh port, when the run says nothing about the code under
    # test: the driver never reached an assertion, or the server died underneath
    # it (every check after that point fails for the same irrelevant reason). A
    # driver that ran and reported a real FAIL against a live server is never
    # retried — that is the signal we are here for.
    checks_ran="$(echo "$out" | grep -acE "^(PASS|FAIL)" || true)"
    if [[ $code -ne 0 ]] && { [[ "$checks_ran" -eq 0 ]] || ! server_up; }; then
        if ensure_server; then
            port=$((port_base + 100 + index))
            if free_port "$port"; then
                retried=" (retried)"
                restore_database
                run_driver "$f" "$port"
                checks_ran="$(echo "$out" | grep -acE "^(PASS|FAIL)" || true)"
            fi
        fi
    fi

    # DRIVER_RETRY_FAILED=1 (CI sets it): a driver that ran and FAILED gets one
    # more run as well. 176 drivers on a shared runner make one timing-sensitive
    # red somewhere in most sweeps, each time a different one and each time
    # green on a rerun, and a gate that is red for that is a gate people learn to
    # rerun without reading. A driver that passes the second time is reported as
    # flaky, kept in the summary and its failed run kept on disk, so the flake is
    # still in front of whoever reads the sweep; one that fails twice fails.
    if [[ $code -ne 0 && "${DRIVER_RETRY_FAILED:-0}" == "1" && -z "${retried:-}" ]] && ensure_server; then
        first_out="$out"
        port=$((port_base + 200 + index))
        if free_port "$port"; then
            restore_database
            run_driver "$f" "$port"
            checks_ran="$(echo "$out" | grep -acE "^(PASS|FAIL)" || true)"
            if [[ $code -eq 0 ]]; then
                retried=" (flaky: failed once, passed on a second run)"
                flaky+=("$name")
                printf '%s\n' "$first_out" > "/tmp/wire-driver-${name}.flaky.log"
                if [[ -n "${GITHUB_ACTIONS:-}" ]]; then
                    first_fail="$(echo "$first_out" | grep -aE "^FAIL|DRIVER ERROR" | head -1)"
                    echo "::warning title=Flaky driver ${name}::Failed once, passed on a second run. ${first_fail}"
                fi
            else
                retried=" (failed twice)"
            fi
        fi
    fi

    # Report what the run actually did. The old version grepped out the LAST
    # summary-looking line regardless of exit code, so a driver that printed
    # "15/15 checks passed" and then threw was reported as
    # "FAIL … 15/15 checks passed" — the count says it all went well and the
    # verdict says otherwise. Trust the summary only on a clean exit.
    if [[ $code -eq 0 ]]; then
        summary="$(echo "$out" | grep -aoE "[0-9]+/[0-9]+ checks passed|All [0-9]+ checks passed" | tail -1)"
        # A few drivers signal only through their exit code.
        [[ -z "$summary" ]] && summary="ran, no summary (exit=0)"
        printf "  ok    %-26s %s%s\n" "$name" "$summary" "${retried:-}"
        pass=$((pass + 1))
    else
        if [[ "$checks_ran" -eq 0 ]]; then
            summary="never ran a check (exit=${code})"
        else
            summary="aborted after ${checks_ran} check(s) (exit=${code})"
        fi
        printf "  FAIL  %-26s %s%s\n" "$name" "$summary" "${retried:-}"
        failed+=("$name")
        echo "$out" | grep -aE "^FAIL|DRIVER ERROR" | head -5 | sed 's/^/            /'

        # Keep the whole run, not just the FAIL lines. A driver that fails only
        # inside a sweep is the hardest kind to diagnose — it passes the moment
        # you run it by hand — so the one run that showed the problem is the one
        # worth keeping. Without this the evidence dies with the sweep.
        log="/tmp/wire-driver-${name}.log"
        printf '%s\n' "$out" > "$log"
        printf '            full output: %s\n' "$log"
    fi
    unset retried
done

echo
# Surface this rather than letting the restarts quietly absorb it: a dev server
# that keeps dying is worth knowing about even when every driver ends up green.
if [[ $server_restarts -gt 0 ]]; then
    echo "note: the preview server was restarted ${server_restarts}× mid-sweep (see /tmp/wire-verify-drivers.log)"
fi

if [[ ${#flaky[@]} -gt 0 ]]; then
    echo "flaky: ${flaky[*]} (failed once, passed on a second run; first runs in /tmp/wire-driver-<name>.flaky.log)"
fi

if [[ ${#failed[@]} -eq 0 ]]; then
    echo "All ${pass} driver(s) passed."
    exit 0
fi

echo "${pass} passed, ${#failed[@]} failed: ${failed[*]}"
exit 1
