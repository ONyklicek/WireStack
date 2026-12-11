<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Install;

use NyonCode\WireBoost\Enums\ProjectRootOrigin;
use NyonCode\WireBoost\Exceptions\InvalidProjectRootException;

/**
 * Where `wire-boost:install` and `wire-boost:update` write — the one place that
 * decides it.
 *
 * In order:
 *
 * 1. a path named with `--path`, relative to the directory the command was
 *    started in;
 * 2. that directory itself, when it holds a `testbench.yaml` (or `.dist`) and is
 *    not the base path — a package run through `vendor/bin/testbench`, whose
 *    base path is the skeleton under `vendor/`;
 * 3. the base path, which is every application.
 */
final class ProjectRootResolver
{
    private string $workingDirectory;

    private string $basePath;

    /**
     * @param  string|null  $workingDirectory  The directory the command was started in; `getcwd()` when null.
     * @param  string|null  $basePath  The application's base path; `base_path()` when null.
     */
    public function __construct(?string $workingDirectory = null, ?string $basePath = null)
    {
        $this->workingDirectory = $workingDirectory ?? (string) getcwd();
        $this->basePath = $basePath ?? base_path();
    }

    /**
     * @throws InvalidProjectRootException When `$path` is given and is not a directory.
     */
    public function resolve(?string $path = null): ProjectRoot
    {
        if ($path !== null && $path !== '') {
            return new ProjectRoot($this->explicit($path), ProjectRootOrigin::Option);
        }

        if ($this->runsUnderTestbench()) {
            return new ProjectRoot($this->normalise($this->workingDirectory), ProjectRootOrigin::Testbench);
        }

        return new ProjectRoot($this->normalise($this->basePath), ProjectRootOrigin::Application);
    }

    /**
     * Whether a directory carries a Testbench configuration.
     */
    public static function hasTestbenchConfig(string $directory): bool
    {
        return is_file($directory.'/testbench.yaml') || is_file($directory.'/testbench.yaml.dist');
    }

    private function runsUnderTestbench(): bool
    {
        return $this->workingDirectory !== ''
            && self::hasTestbenchConfig($this->workingDirectory)
            && $this->normalise($this->workingDirectory) !== $this->normalise($this->basePath);
    }

    private function explicit(string $path): string
    {
        $absolute = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            ? $path
            : $this->workingDirectory.'/'.$path;

        if (! is_dir($absolute)) {
            throw InvalidProjectRootException::notADirectory($path);
        }

        return $this->normalise($absolute);
    }

    private function normalise(string $directory): string
    {
        $real = realpath($directory);

        return rtrim($real === false ? $directory : $real, '/\\');
    }
}
