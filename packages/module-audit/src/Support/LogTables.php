<?php

declare(strict_types=1);

namespace NyonCode\WireModuleAudit\Support;

/**
 * The log tables already found this request.
 *
 * Every filter, option list and screen of the module asks whether the log is
 * there before it reads it, and each question was a round trip to the schema.
 * Bound as a scoped instance, so a found table is remembered for one request
 * (or one job) and no longer; a missing one is never remembered, so a
 * migration run in the meantime is seen at once.
 */
final class LogTables
{
    /** @var array<string, true> */
    private array $found = [];

    public function found(string $table): bool
    {
        return isset($this->found[$table]);
    }

    public function remember(string $table): void
    {
        $this->found[$table] = true;
    }
}
