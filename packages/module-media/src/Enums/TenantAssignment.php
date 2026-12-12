<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Enums;

/**
 * What `wire-module-media:assign-tenant` decided about one row without a
 * tenant, and why.
 *
 * Four answers assign a tenant. The rest leave the row as it is and are
 * reported, because each of them is a choice the command will not make on
 * somebody's behalf: picking one of two companies for a file both of them use
 * hides it from the other one.
 */
enum TenantAssignment: string
{
    /** Every record the file is attached to belongs to this tenant. */
    case ByUsage = 'usage';

    /** Nothing said otherwise, and `--tenant` named one. */
    case ByOption = 'option';

    /** Every file in the folder and below it is this tenant's. */
    case ByContents = 'contents';

    /** An empty folder, filed under a folder of this tenant. */
    case FromParent = 'parent';

    /** Records of several tenants use the file. */
    case MixedOwners = 'mixed';

    /** Nothing tells whose it is, and no `--tenant` was given. */
    case Undecided = 'undecided';

    /** The folder, or one below it, holds a file that has no tenant yet. */
    case HoldsUndecided = 'holds-undecided';

    /** The folder holds files of several tenants. */
    case SpansTenants = 'spans';

    /** The folder's parent belongs to another tenant, or was left without one. */
    case ParentElsewhere = 'parent-elsewhere';

    /** The tenant already has a folder at this path. */
    case PathTaken = 'path-taken';

    /** Whether the row is given a tenant. */
    public function assigns(): bool
    {
        return in_array($this, [self::ByUsage, self::ByOption, self::ByContents, self::FromParent], true);
    }

    /** What the command prints beside the row. */
    public function explain(): string
    {
        return match ($this) {
            self::ByUsage => 'every record using it is this tenant\'s',
            self::ByOption => 'given by --tenant',
            self::ByContents => 'every file in it is this tenant\'s',
            self::FromParent => 'empty; follows its parent folder',
            self::MixedOwners => 'used by records of several tenants',
            self::Undecided => 'nothing says whose it is; pass --tenant',
            self::HoldsUndecided => 'holds files that have no tenant yet',
            self::SpansTenants => 'holds files of several tenants',
            self::ParentElsewhere => 'its parent folder is not this tenant\'s',
            self::PathTaken => 'the tenant already has a folder at this path',
        };
    }
}
