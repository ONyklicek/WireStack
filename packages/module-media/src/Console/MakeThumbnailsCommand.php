<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Console;

use Illuminate\Console\Command;
use League\Flysystem\FilesystemException;
use NyonCode\WireModuleMedia\Actions\MakeThumbnail;
use NyonCode\WireModuleMedia\Console\Concerns\RunsInEachTenant;
use NyonCode\WireModuleMedia\Exceptions\MediaException;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Support\AvifVariants;
use NyonCode\WireModuleMedia\Support\ResponsiveWidths;
use NyonCode\WireModuleMedia\Support\Thumbnails;

/**
 * `php artisan wire-module-media:thumbnails` — give the files already in the
 * library the preview they were uploaded without.
 *
 * The reason this exists rather than a migration: thumbnails arrived after the
 * library did, so every installation has files with none, and a migration cannot
 * read images. It is also what you run after changing the configured width,
 * with `--force`.
 *
 * Chunked, because a media library is exactly the table somebody has fifty
 * thousand rows in, and loading them all to resize them is how a command that
 * was meant to help takes the server down.
 *
 * **Safe to run again, and to stop half-way.** Each file is finished or left
 * as it was — copies first, the row last — and a run without `--force` only
 * does what is missing, so the answer to a run that died, or a disk that timed
 * out on a few files, is the same command again. Those files are counted and
 * the command fails, so a scheduler sees it. `--queue` hands each file to the
 * queue instead, where a failing disk is retried by the worker.
 */
class MakeThumbnailsCommand extends Command
{
    use RunsInEachTenant;

    protected $signature = 'wire-module-media:thumbnails
        {--force : Remake thumbnails that already exist}
        {--size= : Fill in one named size only, leaving the others alone}
        {--widths : Fill in the configured widths only, leaving the named sizes alone}
        {--queue : Queue each file rather than resizing it here}
        {--tenant=* : Under tenancy, only these tenants (key or route key); every one by default}';

    protected $description = 'Make the missing thumbnails for files already in the library';

    public function handle(MakeThumbnail $make): int
    {
        $force = (bool) $this->option('force');
        $size = $this->option('size');
        $size = is_string($size) && $size !== '' ? $size : null;

        if ($size !== null && ! array_key_exists($size, MakeThumbnail::sizes())) {
            $this->error(sprintf('There is no size called "%s". Configured: %s.', $size, implode(', ', array_keys(MakeThumbnail::sizes()))));

            return self::FAILURE;
        }

        if ($this->option('widths')) {
            if (ResponsiveWidths::all() === []) {
                $this->error('No widths are configured: set wire-module-media.thumbnails.responsive.widths first.');

                return self::FAILURE;
            }

            $size = MakeThumbnail::WIDTHS;
        }

        return $this->inEachTenant(fn (): int => $this->makeAll($make, $force, $size));
    }

    private function makeAll(MakeThumbnail $make, bool $force, ?string $size): int
    {
        // A named size — or the widths — is asked of every row, because the
        // rows that need it are exactly the ones that already have a thumbnail:
        // they were made before it existed. Without either, a row that has
        // everything is skipped by the action without being read.
        // AVIF the same: switched on, the rows that need it are the ones that
        // already have their WebP copies.
        $query = Media::query()->when(! $force && $size === null && ResponsiveWidths::all() === [] && ! AvifVariants::requested(), fn ($q) => $q->whereNull('thumb_path'));
        $total = $query->count();

        if ($total === 0) {
            $this->info('Every file that can have a thumbnail already has one.');

            return self::SUCCESS;
        }

        $queue = (bool) $this->option('queue');
        $bar = $this->output->createProgressBar($total);
        $made = 0;
        $failed = 0;

        $query->chunkById(100, function ($media) use ($make, $force, $size, $queue, $bar, &$made, &$failed): void {
            foreach ($media as $file) {
                $bar->advance();

                if ($queue) {
                    Thumbnails::enqueue($file, $force, $size);
                    $made++;

                    continue;
                }

                // Never throws for a file it cannot handle, so one PDF in the
                // middle of the library does not stop the other forty thousand.
                // A disk that fails is counted rather than ending the run.
                try {
                    $made += $make->orFail($file, $force, $size) ? 1 : 0;
                } catch (FilesystemException|MediaException $e) {
                    report($e);
                    $failed++;
                }
            }
        });

        $bar->finish();
        $this->newLine(2);

        if ($queue) {
            $this->info("Queued {$made} file(s).");

            return self::SUCCESS;
        }

        // Both numbers, because the difference is the answer: the rest are files
        // that cannot have a thumbnail — a PDF, an SVG, a file that is gone —
        // and that is not a failure to investigate.
        $this->info("Made {$made} thumbnail(s) out of {$total} file(s) looked at.");

        if ($failed > 0) {
            $this->error("{$failed} file(s) could not be read or written on their disk. Run the command again to finish them.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
