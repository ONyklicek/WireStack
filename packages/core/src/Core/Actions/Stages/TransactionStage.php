<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Actions\Stages;

use Closure;
use Illuminate\Support\Facades\DB;
use NyonCode\WireCore\Core\Actions\ActionContext;
use NyonCode\WireCore\Core\Actions\ActionResult;

/**
 * Runs the rest of the pipeline in one database transaction, when the action
 * asked for one.
 *
 * Outermost of the default stages, so the before hooks, the callback and the
 * after hooks commit or roll back together: an exception at record 400 of a
 * bulk set takes records 1–399 back with it. An action that did not ask passes
 * straight through — the context carries no `transaction` entry.
 *
 * The entry is the connection name to open the transaction on, or `''` for the
 * default connection.
 */
final class TransactionStage implements ActionStage
{
    /**
     * {@inheritDoc}
     */
    public function handle(ActionContext $context, Closure $next): ActionResult
    {
        $connection = $context->get('transaction');

        if (! is_string($connection)) {
            return $next($context);
        }

        return DB::connection($connection === '' ? null : $connection)
            ->transaction(fn (): ActionResult => $next($context));
    }
}
