<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Tenancy\Contracts;

use NyonCode\WireCore\Core\Tenancy\Concerns\BelongsToTenant;
use NyonCode\WireCore\Core\Tenancy\Tenancy;

/**
 * A tenant-owned model that can say it is not scoped right now.
 *
 * {@see BelongsToTenant} is the application saying "this table is tenant-owned",
 * and for the application's own models that is the whole answer. A model a
 * package ships is in a different position: the package cannot know whether the
 * application that installed it has migrated the tenant column yet, or wants
 * one library shared by every tenant. Such a model implements this and answers
 * from its own setting; {@see Tenancy::scopes()} asks it after asking whether
 * tenancy is on at all, so an application without tenancy never reaches it.
 *
 * Answering false switches off both halves together — the read scope and the
 * attribution on create — because a model scoped on read and not attributed on
 * write (or the reverse) is the one state that loses rows.
 */
interface TogglesTenantScope
{
    public function isTenantScoped(): bool;
}
