<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * An action whose run commits or rolls back as one.
 *
 * Opt-in, deliberately. A transaction around a callback that calls a payment
 * gateway, sends mail or writes to a second database does not take those back,
 * and a long bulk set held in one transaction holds its locks for as long as it
 * runs. An action that only writes rows of its own asks for it:
 *
 *   BulkAction::make('post')->transaction()->action(fn ($records) => …)
 *
 * The connection is the one named here, else the acted-on record's, else the
 * default one.
 */
trait CanBeTransactional
{
    protected bool $runsInTransaction = false;

    protected ?string $transactionConnection = null;

    /** Run the before hooks, the callback and the after hooks in one database transaction. */
    public function transaction(bool $condition = true, ?string $connection = null): static
    {
        $this->runsInTransaction = $condition;
        $this->transactionConnection = $connection;

        return $this;
    }

    public function runsInTransaction(): bool
    {
        return $this->runsInTransaction;
    }

    /**
     * The connection the transaction opens on, or `''` for the default one;
     * null when the action does not run in a transaction.
     */
    public function resolveTransactionConnection(mixed $record = null): ?string
    {
        if (! $this->runsInTransaction) {
            return null;
        }

        if ($this->transactionConnection !== null) {
            return $this->transactionConnection;
        }

        return $record instanceof Model ? (string) $record->getConnectionName() : '';
    }
}
