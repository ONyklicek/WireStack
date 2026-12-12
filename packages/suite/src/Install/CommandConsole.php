<?php

declare(strict_types=1);

namespace NyonCode\Wire\Install;

use Illuminate\Console\Command;
use NyonCode\WireCore\Foundation\Setup\CommandSetupConsole;
use NyonCode\WireCore\Foundation\Setup\Contracts\SetupConsole;

/**
 * The setup console `wire:install` used to own.
 *
 * Kept so code that constructs it keeps working; every call is forwarded to
 * {@see CommandSetupConsole}, which is where the adapter lives now, in
 * `wire-core` beside the contract it implements.
 *
 * @deprecated 2.12 Use {@see CommandSetupConsole}. Removed in 3.0.
 */
final readonly class CommandConsole implements SetupConsole
{
    private CommandSetupConsole $console;

    public function __construct(Command $command, bool $interactive)
    {
        $this->console = new CommandSetupConsole($command, $interactive);
    }

    public function ask(string $question, ?string $default = null): string
    {
        return $this->console->ask($question, $default);
    }

    public function secret(string $question): string
    {
        return $this->console->secret($question);
    }

    public function confirm(string $question, bool $default = true): bool
    {
        return $this->console->confirm($question, $default);
    }

    public function choose(string $question, array $options, ?string $default = null): string
    {
        return $this->console->choose($question, $options, $default);
    }

    public function select(string $question, array $options, array $default = []): array
    {
        return $this->console->select($question, $options, $default);
    }

    public function note(string $message): void
    {
        $this->console->note($message);
    }

    public function warn(string $message): void
    {
        $this->console->warn($message);
    }

    public function isInteractive(): bool
    {
        return $this->console->isInteractive();
    }
}
