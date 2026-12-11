<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Export;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use NyonCode\WireCore\Foundation\Support\QueuedHostState;
use NyonCode\WireTable\Routing\ExportRoutes;

/**
 * One-use links to an export the browser downloads from {@see ExportRoutes}.
 *
 * The link carries a random token and nothing else. What the export is — the
 * table's class, the state it was asked under, the component's own properties,
 * the format — waits in the cache under that token for a few minutes, bound to
 * the user who asked. The download redeems it once, as that user; a second
 * request, another user or an expired token finds nothing.
 */
final class ExportDownloads
{
    private const PREFIX = 'wire-table:export:';

    private const TTL_SECONDS = 300;

    /** Whether the download route is placed, so a link would lead somewhere. */
    public function routed(): bool
    {
        return Route::has(ExportRoutes::DOWNLOAD);
    }

    /**
     * @param  array<string, mixed>  $tableState
     */
    public function issue(object $host, ExportFormat $format, array $tableState): string
    {
        $token = Str::random(40);

        Cache::put(self::PREFIX.$token, [
            'host' => $host::class,
            'format' => $format->value,
            'state' => $tableState,
            'hostState' => serialize(app(QueuedHostState::class)->capture($host)),
            'user' => Auth::id(),
        ], self::TTL_SECONDS);

        return route(ExportRoutes::DOWNLOAD, ['token' => $token]);
    }

    /**
     * The export a token stands for, taken out of the cache — or null when it is
     * unknown, used, expired, or another user's.
     *
     * @return array{host: class-string, format: string, state: array<string, mixed>, hostState: array<string, mixed>}|null
     */
    public function redeem(string $token): ?array
    {
        $ticket = Cache::pull(self::PREFIX.$token);

        if (! is_array($ticket)
            || ($ticket['user'] ?? null) !== Auth::id()
            || ! is_string($ticket['host'] ?? null) || ! class_exists($ticket['host'])
            || ! is_string($ticket['format'] ?? null)
            || ! is_array($ticket['state'] ?? null)
            || ! is_string($ticket['hostState'] ?? null)) {
            return null;
        }

        $hostState = unserialize($ticket['hostState']);

        return [
            'host' => $ticket['host'],
            'format' => $ticket['format'],
            'state' => $ticket['state'],
            'hostState' => is_array($hostState) ? $hostState : [],
        ];
    }
}
