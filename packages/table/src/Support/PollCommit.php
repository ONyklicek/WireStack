<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Support;

use Illuminate\Http\Request;
use Livewire\Component;
use Livewire\Features\SupportEvents\SupportEvents;

/**
 * Whether a poll tick is the only thing this request asks of a component.
 *
 * A tick answers with the data alone — rows, or the data region — and skips the
 * component's render. That is only right when nothing else rides in the same
 * request: Livewire pools what one component queued in one tick into one commit,
 * so a tick can arrive beside a field update in an open modal, a per-page change
 * or a cell save, and each of those wants the render a skip would swallow.
 * Livewire decides the skip after the LAST call, so the tick cannot see a call
 * queued after it — which is why this reads the whole commit from the request
 * rather than tracking what has run so far.
 *
 * A call that asks for no render of its own does not count either: a method or
 * an event listener marked `#[Renderless]`, or a call sent as renderless. That is
 * the shape of a status report a page sends to every component after it loads —
 * it lands in the same request as the first tick, and counting it made that tick
 * render the whole component for nothing. Such a call that does want a render
 * after all must say so itself: `forceRender()` stops a skip asked for after it,
 * and Livewire keeps a skip asked for before it, so a call that may run after
 * the tick also takes that skip back.
 *
 * Anything it cannot read means "not alone": the tick then renders like any
 * other request, which is the behaviour from before it learned to stay small.
 */
final class PollCommit
{
    /**
     * @param  list<string>  $pollMethods  the calls a tick is made of
     * @param  Component|null  $component  the component itself, to read which of its calls are renderless
     */
    public static function isAlone(string $componentId, array $pollMethods, ?Request $request = null, ?Component $component = null): bool
    {
        $request ??= request();

        foreach ((array) $request->input('components', []) as $commit) {
            if (! is_array($commit) || ! is_string($commit['snapshot'] ?? null)) {
                continue;
            }

            $snapshot = json_decode($commit['snapshot'], true);

            if (! is_array($snapshot) || ($snapshot['memo']['id'] ?? null) !== $componentId) {
                continue;
            }

            if (! empty($commit['updates'])) {
                return false;
            }

            foreach ((array) ($commit['calls'] ?? []) as $call) {
                if (in_array($call['method'] ?? null, $pollMethods, true)) {
                    continue;
                }

                if ($component === null || ! is_array($call) || ! self::isRenderless($component, $call)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * Whether Livewire itself would leave this call out of the render — the same
     * question it asks before skipping one, answered the same way: the call's own
     * metadata, or the `#[Renderless]` attribute on the method it reaches, which
     * for an event is its listener rather than `__dispatch`.
     *
     * @param  array<mixed>  $call
     */
    private static function isRenderless(Component $component, array $call): bool
    {
        if (($call['metadata']['renderless'] ?? false) === true) {
            return true;
        }

        $method = $call['method'] ?? null;

        if (! is_string($method)) {
            return false;
        }

        if ($method === '__dispatch') {
            $event = $call['params'][0] ?? null;

            if (! is_string($event) || ! in_array($event, SupportEvents::getListenerEventNames($component), true)) {
                return false;
            }

            $method = SupportEvents::getListenerMethodName($component, $event);

            if (! is_string($method)) {
                return false;
            }
        }

        return (bool) $component->isRenderlessMethod($method);
    }
}
