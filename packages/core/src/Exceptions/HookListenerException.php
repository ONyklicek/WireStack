<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Exceptions;

use NyonCode\WireCore\Foundation\Contracts\WireException;
use RuntimeException;
use Throwable;

/**
 * What is reported when an isolated hook listener throws.
 *
 * Never thrown: the dispatch it describes has already carried on. It exists so
 * the one report names the hook, the listener and whose listener it is — the
 * three facts the original exception cannot carry — while the original stays
 * attached as `previous`, with its own class, message and trace.
 */
final class HookListenerException extends RuntimeException implements WireException
{
    private function __construct(
        string $message,
        public readonly string $hook,
        public readonly string $listener,
        public readonly ?string $owner,
        Throwable $previous,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * A listener of an isolated hook threw, and the dispatch went on without it.
     *
     * @param  string  $listener  How the listener reads in a stack trace: `Closure@file:line` or `Class::method`.
     */
    public static function isolated(string $hook, string $listener, ?string $owner, Throwable $previous): self
    {
        $whose = $owner === null ? '' : " (owner '{$owner}')";

        return new self(
            "Listener {$listener}{$whose} of hook '{$hook}' threw ".$previous::class.': '.$previous->getMessage().
            '. The hook isolates its listeners, so the dispatch carried on without this one\'s result.',
            $hook,
            $listener,
            $owner,
            $previous,
        );
    }

    /**
     * Log context: Laravel's exception handler merges what this returns into
     * the report, so the three facts are searchable fields and not only text.
     *
     * @return array{hook: string, listener: string, owner: string|null}
     */
    public function context(): array
    {
        return [
            'hook' => $this->hook,
            'listener' => $this->listener,
            'owner' => $this->owner,
        ];
    }
}
