<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use NyonCode\WireModuleMedia\Enums\TenantAssignment;

/**
 * One row `wire-module-media:assign-tenant` looked at: a file or a folder that
 * had no tenant, what it was given and why — or why it was left.
 */
final readonly class AssignedTenant
{
    public const FILE = 'file';

    public const FOLDER = 'folder';

    /**
     * @param  self::FILE|self::FOLDER  $kind
     * @param  array<int, string>  $owners  The tenants of the records using a file, when there are several.
     */
    public function __construct(
        public string $kind,
        public int|string $id,
        public string $label,
        public TenantAssignment $reason,
        public int|string|null $tenant = null,
        public array $owners = [],
    ) {}

    public function assigned(): bool
    {
        return $this->reason->assigns();
    }
}
