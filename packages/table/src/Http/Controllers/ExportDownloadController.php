<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Http\Controllers;

use NyonCode\WireCore\Foundation\Support\QueuedHostState;
use NyonCode\WireTable\Export\ExportDownloads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams the export a one-use link stands for.
 *
 * The table is rebuilt the way the user saw it — its class, its own public
 * properties, the state it was asked under — and asked again whether this user
 * may export it in this format, then streams the file row by row.
 */
final class ExportDownloadController
{
    public function __invoke(string $token, ExportDownloads $downloads): StreamedResponse
    {
        $ticket = $downloads->redeem($token);

        abort_if($ticket === null, 404);

        $host = app($ticket['host']);

        abort_unless(is_object($host) && method_exists($host, 'streamTableExport') && method_exists($host, 'mountWithTable'), 404);

        app(QueuedHostState::class)->restore($host, $ticket['hostState']);
        $host->mountWithTable();

        if (isset($host->tableState)) {
            $host->tableState->replace($ticket['state']);
        }

        return $host->streamTableExport($ticket['format']);
    }
}
