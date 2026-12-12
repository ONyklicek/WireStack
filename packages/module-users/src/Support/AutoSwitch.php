<?php

declare(strict_types=1);

namespace NyonCode\WireModuleUsers\Support;

use Closure;
use NyonCode\WireCore\Foundation\Support\AutoSwitch as CoreAutoSwitch;

/**
 * A setting that is `true`, `false` or `'auto'` — roles, teams, avatars, two
 * factor and passkeys all answer whether they are on this way.
 *
 * The reading itself lives in wire-core ({@see CoreAutoSwitch}), because the
 * media library's tenancy switch reads the same way and must not read it
 * differently. This keeps the name the module's own classes have always used.
 */
final class AutoSwitch
{
    /**
     * @param  Closure(): bool  $detected
     */
    public static function on(string $key, Closure $detected): bool
    {
        return CoreAutoSwitch::on($key, $detected);
    }

    public static function read(string $key): bool|string|null
    {
        return CoreAutoSwitch::read($key);
    }
}
