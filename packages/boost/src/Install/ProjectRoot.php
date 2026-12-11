<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Install;

use NyonCode\WireBoost\Enums\ProjectRootOrigin;

/**
 * The directory the agents work in, and so the one their files are written to.
 *
 * In an application that is the base path. In a package developed under
 * Testbench it is not: the base path there is the skeleton inside
 * `vendor/orchestra/testbench-core/laravel`, and a `CLAUDE.md` written into it
 * is out of every agent's sight and gone on the next `composer update`.
 * {@see ProjectRootResolver} decides which; this carries the answer to every
 * writer, so they cannot disagree about it.
 */
final readonly class ProjectRoot
{
    public function __construct(public string $path, public ProjectRootOrigin $origin = ProjectRootOrigin::Application) {}

    /**
     * A path inside the root.
     */
    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->path : $this->path.'/'.ltrim($relative, '/');
    }

    /**
     * One line saying where the files go, and why there.
     */
    public function describe(): string
    {
        return match ($this->origin) {
            ProjectRootOrigin::Option => "Writing to [{$this->path}], as --path asked.",
            ProjectRootOrigin::Testbench => "Writing to [{$this->path}]: a package under Testbench, whose base path is the skeleton in vendor/. Pass --path to choose another.",
            ProjectRootOrigin::Application => "Writing to [{$this->path}].",
        };
    }

    /**
     * Whether the root is a package run under Testbench rather than an application.
     *
     * Read off the directory rather than off how it was found, so a package
     * named with `--path` is one too: it has a Testbench config and no `artisan`.
     */
    public function isPackage(): bool
    {
        return ! is_file($this->path('artisan')) && ProjectRootResolver::hasTestbenchConfig($this->path);
    }

    /**
     * The command line an agent starts the MCP server with, from this root.
     *
     * @return array{command: string, args: array<int, string>}
     */
    public function mcpLauncher(): array
    {
        return [
            'command' => 'php',
            'args' => [$this->isPackage() ? 'vendor/bin/testbench' : 'artisan', 'wire-boost:mcp'],
        ];
    }
}
