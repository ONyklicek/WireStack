<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

use Closure;
use NyonCode\WireCore\Foundation\Support\ReadPass;

/**
 * Keep an answer for the rest of the open {@see ReadPass}.
 *
 * Outside a pass the resolver runs every time, so a component that uses this
 * behaves exactly as one that does not. Inside one, the first answer for a key
 * is the answer until the pass closes.
 *
 * Held in an array, not an object, on purpose: a repeater clones its item schema
 * from a template, and a clone must not share the template's answers. The key
 * names what the answer depends on beyond the pass — a field's state path, for
 * one whose closures read `$get` — so a clone made mid-pass, which copies the
 * array, still asks again under its own path.
 */
trait InteractsWithReadPass
{
    /** @var array{pass: int|null, values: array<string, mixed>} */
    private array $readPassMemo = ['pass' => null, 'values' => []];

    /**
     * @template T
     *
     * @param  Closure(): T  $resolve
     * @return T
     */
    protected function rememberForReadPass(string $key, Closure $resolve): mixed
    {
        $pass = ReadPass::current();

        if ($pass === null) {
            return $resolve();
        }

        $key .= "\0".$this->readPassScope();

        if ($this->readPassMemo['pass'] !== $pass) {
            $this->readPassMemo = ['pass' => $pass, 'values' => []];
        } elseif (array_key_exists($key, $this->readPassMemo['values'])) {
            return $this->readPassMemo['values'][$key];
        }

        return $this->readPassMemo['values'][$key] = $resolve();
    }

    /** Drop what the open pass kept under `$key` — its input was just set again. */
    protected function forgetForReadPass(string $key): void
    {
        $prefix = $key."\0";

        foreach (array_keys($this->readPassMemo['values']) as $kept) {
            if (str_starts_with($kept, $prefix)) {
                unset($this->readPassMemo['values'][$kept]);
            }
        }
    }

    /**
     * What else an answer depends on: the component's name and, for one bound
     * to state, its state path — the `$get` a closure is handed reads from there.
     */
    private function readPassScope(): string
    {
        $scope = method_exists($this, 'getName') ? (string) $this->getName() : '';

        return method_exists($this, 'getStatePath') ? $scope."\0".$this->getStatePath() : $scope;
    }
}
