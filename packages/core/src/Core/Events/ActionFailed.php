<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Events;

use Throwable;

/**
 * Dispatched when an action's callback — or a before/after hook around it —
 * throws.
 *
 * The exception has already been reported through the application's handler
 * and the user has been told; this is for whoever wants to react to the
 * failure itself (an audit trail, a metric, a page to an on-call channel).
 * {@see ActionExecuted} follows it with `success: false`, so a listener that
 * pairs it with {@see ActionExecuting} is never left open.
 */
final readonly class ActionFailed
{
    public function __construct(
        public string $tableId,
        public string $actionName,
        /** @var array<int, mixed> */
        public array $recordIds,
        public Throwable $exception,
        public bool $queued = false,
    ) {}
}
