<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Exceptions;

use NyonCode\WireCore\Foundation\Contracts\WireException;
use UnexpectedValueException;

/**
 * Thrown when a hook listener answers outside the contract of its hook.
 *
 * A typed hook hands each listener its payload object and takes back either
 * that object (or one of the same class) or nothing. Anything else used to be
 * dropped without a word, so a listener that forgot its `return`, or returned
 * the query it had just narrowed, looked exactly like a listener that chose to
 * change nothing. This names the listener, so the mistake is found where it was
 * made rather than by noticing that a change never arrived.
 */
final class HookContractException extends UnexpectedValueException implements WireException
{
    private function __construct(
        string $message,
        public readonly string $hook,
        public readonly string $listener,
        public readonly string $expected,
        public readonly string $actual,
    ) {
        parent::__construct($message);
    }

    /**
     * A typed listener returned something that is neither its payload nor null.
     *
     * @param  string  $listener  How the listener reads in a stack trace: `Closure@file:line` or `Class::method`.
     * @param  string  $expected  The payload class the listener received.
     * @param  string  $actual  The debug type of what it returned.
     */
    public static function wrongReturnType(string $hook, string $listener, string $expected, string $actual): self
    {
        return new self(
            "Listener {$listener} of hook '{$hook}' returned {$actual}. A typed hook listener returns the ".
            "{$expected} it received (or one of the same class) to pass it on, or null to leave it unchanged; ".
            'anything else is ignored, so whatever the listener meant to change did not happen.',
            $hook,
            $listener,
            $expected,
            $actual,
        );
    }
}
