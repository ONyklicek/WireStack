<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Export\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use NyonCode\WireCore\Actions\Jobs\RunActionJob;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use NyonCode\WireCore\Notifications\Notification;
use NyonCode\WireCore\Notifications\NotificationManager;
use NyonCode\WireTable\Exceptions\ExportException;
use NyonCode\WireTable\Export\Contracts\Exporter;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Export\TableExport;
use Throwable;

/**
 * Writes an export to a disk, then says where it is.
 *
 * A queued export is a **different delivery**, not the same one moved: a
 * download is a response, and a job has none to return. So this writes the file
 * and reports the path — which is the whole reason the exporters grew
 * {@see Exporter::writeTo()} first, rather
 * than this job growing a second copy of "turn records into a file".
 *
 * **What it carries is a component class and a format**, for the reason
 * {@see RunActionJob} carries names and keys: a
 * query is closures and a builder, neither of which survives serialization, and
 * an export of ten thousand rows serialized into a payload would be the thing it
 * was meant to avoid. The host is rebuilt and asked for its filtered query, so
 * the export is over the data as it is when the job runs.
 *
 * The completion notification is why N came first: by the time a large export
 * finishes there is no request left to flash into — so it is stored for the bell
 * when the configured driver would hand it to a page nobody is rendering
 * ({@see NotificationManager::sendFromQueue()}).
 *
 * Before it writes a row the worker asks the host again whether this user may
 * export in this format: a permission revoked while the job waited is noticed.
 * It is tried once, bounded by `wire-core.actions.queue.timeout`, and
 * `failed()` tells the user. Encrypted in the queue, since the table state it
 * carries holds what the user searched and filtered for.
 */
class RunExportJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Tried once: a half-written export is written again by asking again. */
    public int $tries = 1;

    /** Seconds the worker lets it run — `wire-core.actions.queue.timeout`. */
    public int $timeout = 900;

    /**
     * @param  class-string  $host  The table component whose filtered query is exported.
     * @param  string  $format  An {@see ExportFormat} value.
     * @param  string|null  $disk  Filesystem disk; the default when null.
     * @param  array<string, mixed>  $state  The table state the export was asked for under.
     */
    public function __construct(
        public readonly string $host,
        public readonly string $format = 'csv',
        public readonly ?string $disk = null,
        public readonly string $directory = 'exports',
        public readonly array $state = [],
        public readonly QueuedInitiator $initiator = new QueuedInitiator,
    ) {
        $this->timeout = max(1, (int) config('wire-core.actions.queue.timeout', 900));
    }

    /** Tell the user who asked that the export failed. */
    public function failed(?Throwable $exception = null): void
    {
        NotificationManager::sendFromQueue(
            Notification::error(__('wire-table::messages.export_failed')),
            QueuedInitiator::carriedBy($this)->user(),
        );
    }

    public function handle(): void
    {
        $host = app($this->host);

        if (! is_object($host)) {
            return;
        }

        // Before the host is built: its query may be scoped by auth(), and an
        // export run as nobody would read whatever nobody may see.
        QueuedInitiator::carriedBy($this)->runAs(
            fn () => $this->export($host),
            fn () => throw ExportException::initiatorUnavailable($this->host),
        );
    }

    private function export(object $host): void
    {
        if (! method_exists($host, 'buildTableExport')) {
            return;
        }

        // Mounted, then given back the state it was queued under. Mounting seeds
        // the defaults every component needs; replacing puts the user's filters
        // over them.
        if (method_exists($host, 'mountWithTable')) {
            $host->mountWithTable();
        }

        if ($this->state !== [] && isset($host->tableState)) {
            $host->tableState->replace($this->state);
        }

        // Asked again, as the user, now: a permission revoked while the job
        // waited refuses it rather than writing the file anyway.
        $format = ExportFormat::from($this->format);

        if (method_exists($host, 'allowsTableExport') && ! $host->allowsTableExport($format)) {
            NotificationManager::sendFromQueue(Notification::warning(__('wire-table::messages.export_refused')));

            return;
        }

        /** @var array{0: TableExport, 1: mixed, 2: array<int, mixed>} $prepared */
        $prepared = $host->buildTableExport($format);

        [$export, $query, $columns] = $prepared;

        // A directory per run: two exports of one table share a file name, and
        // the second must not overwrite the file the first one's notification
        // points at — possibly another user's data.
        $directory = trim($this->directory, '/').'/'.Str::ulid()->toBase32();

        $path = $export->store($query, $columns, $this->disk, $directory);

        $this->announce($path);
    }

    /** Say it is ready, and where. */
    private function announce(string $path): void
    {
        NotificationManager::sendFromQueue(Notification::success(__('wire-table::messages.export_ready', ['file' => basename($path)])));
    }
}
