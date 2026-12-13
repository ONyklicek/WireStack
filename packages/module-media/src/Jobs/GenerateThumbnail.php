<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use League\Flysystem\FilesystemException;
use NyonCode\WireModuleMedia\Actions\MakeThumbnail;
use NyonCode\WireModuleMedia\Exceptions\MediaException;
use NyonCode\WireModuleMedia\Models\Media;

/**
 * Making a thumbnail somewhere other than the request that uploaded the file.
 *
 * Resizing a large photograph is seconds, and they are seconds the person who
 * dropped it spends watching a spinner. Off by default all the same: a queue
 * nobody is working would mean thumbnails that never appear, which is worse than
 * an upload that takes a moment. `wire-module-media.thumbnails.queue` is the
 * switch, and it is worth throwing wherever a worker is actually running.
 *
 * **The row is already saved by the time this runs**, so a failed job costs a
 * thumbnail and nothing else — the file is on the disk, the library shows it
 * scaled by the browser, and `wire-module-media:thumbnails` picks it up later.
 * That is the same fallback every other reason a thumbnail cannot be made uses.
 *
 * **A disk that fails is tried again.** On S3 the original is read and every
 * copy written over the network, and a timeout there is not "this file cannot
 * have a thumbnail" — so a worker releases the job and tries again, up to
 * `$tries` times, before giving up as quietly as an inline upload would. Every
 * attempt is safe to repeat: the copies overwrite, and the row is written last.
 *
 * **In the tenant it was dispatched in.** wire-core carries the current tenant
 * in every queued payload and enters it before `handle()`, so the copies are
 * written and the row updated inside the file's own tenant.
 */
class GenerateThumbnail implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Attempts before a failing disk is given up on. */
    public int $tries = 3;

    /** Seconds before each retry: a bucket that timed out is given a moment. */
    public int $backoff = 30;

    /**
     * @param  string|null  $only  One named size, {@see MakeThumbnail::WIDTHS} or {@see MakeThumbnail::CROPS}; null for everything.
     */
    public function __construct(public Media $media, public bool $force = false, public ?string $only = null) {}

    public function handle(MakeThumbnail $make): void
    {
        try {
            $make->orFail($this->media, $this->force, $this->only);
        } catch (FilesystemException|MediaException $e) {
            // On a worker with attempts left, again later. Inline (`sync`), or
            // out of attempts, the answer is the one every upload gets: no
            // thumbnail, reported, and the backfill picks it up.
            if ($this->job !== null && ! $this->job instanceof SyncJob && $this->attempts() < $this->tries) {
                $this->release($this->backoff);

                return;
            }

            report($e);
        }
    }

    /**
     * A media row deleted before the job ran takes the job with it.
     *
     * `SerializesModels` throws `ModelNotFoundException` for a missing model,
     * which would retry and fail a job whose whole subject is gone. Deleting a
     * file two seconds after uploading it is a thing people do.
     */
    public function failed(): void
    {
        // Nothing to undo: the row and the file are independent of this, and a
        // missing thumbnail is a state every view already handles.
    }
}
