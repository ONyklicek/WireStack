<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Install;

use Illuminate\Support\Facades\Blade;
use NyonCode\WireBoost\Support\WirePackages;
use Symfony\Component\Finder\Finder;

/**
 * Gathers the wireStack guideline files (those shipped with the package plus any
 * project overrides in .ai/guidelines), renders them, and merges the resulting
 * block into an agent guideline file between stable markers so re-running the
 * installer is idempotent.
 */
class GuidelineComposer
{
    private const START_MARKER = '<!-- wire-boost:guidelines:start -->';

    private const END_MARKER = '<!-- wire-boost:guidelines:end -->';

    /**
     * @param  array<int, string>  $directories
     */
    public function __construct(private array $directories, private WirePackages $packages) {}

    /**
     * The shipped guidelines plus the project's own in `.ai/guidelines` under `$root` —
     * where {@see ProjectRootResolver} points when no root is given.
     */
    public static function default(?ProjectRoot $root = null): self
    {
        $root ??= app(ProjectRootResolver::class)->resolve();

        return new self([
            dirname(__DIR__, 2).'/resources/boost/guidelines',
            $root->path('.ai/guidelines'),
        ], app(WirePackages::class));
    }

    /**
     * Render and concatenate every guideline document whose package this
     * application has.
     */
    public function compose(): string
    {
        $directories = array_values(array_filter($this->directories, 'is_dir'));

        if ($directories === []) {
            return '';
        }

        $sections = [];

        foreach (Finder::create()->files()->in($directories)->name(['*.md', '*.blade.php'])->sortByName() as $file) {
            if (! $this->packages->shipsResource($this->resourceName($file->getFilename()))) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            $sections[] = str_ends_with($file->getFilename(), '.blade.php')
                ? trim(Blade::render($contents))
                : trim($contents);
        }

        return implode("\n\n", array_filter($sections));
    }

    /**
     * The package a guideline file is named after — `wire-panels.blade.php` and
     * `wire-panels.md` are the same guideline written two ways, so both extensions
     * come off rather than only the last one `pathinfo()` would see.
     */
    private function resourceName(string $filename): string
    {
        return (string) preg_replace('/\.(md|blade\.php)$/', '', $filename);
    }

    /**
     * Merge the composed guidelines into a target file between markers.
     */
    public function installInto(string $path): void
    {
        $block = self::START_MARKER."\n".$this->compose()."\n".self::END_MARKER;
        $existing = is_file($path) ? (string) file_get_contents($path) : '';

        if ($existing !== '' && str_contains($existing, self::START_MARKER) && str_contains($existing, self::END_MARKER)) {
            $merged = (string) preg_replace(
                '/'.preg_quote(self::START_MARKER, '/').'.*?'.preg_quote(self::END_MARKER, '/').'/s',
                $block,
                $existing,
            );
        } else {
            $merged = $existing === '' ? $block."\n" : rtrim($existing)."\n\n".$block."\n";
        }

        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($path, $merged);
    }
}
