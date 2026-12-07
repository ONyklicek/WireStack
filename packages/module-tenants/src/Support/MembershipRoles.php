<?php

declare(strict_types=1);

namespace NyonCode\WireModuleTenants\Support;

use Closure;
use NyonCode\WireModuleTenants\Enums\MemberRole;

/**
 * Who is what in a company, read once a request.
 *
 * A members list asks the role of every row several times over — once per
 * action that might be offered, once for the badge, once more for "the last
 * owner" — and it used to be a query each time: about ten a member. Bound as a
 * scoped instance, so it lives for one request (or one job) and no longer, and
 * {@see Membership} forgets it on every change it makes.
 */
final class MembershipRoles
{
    /** @var array<string, array<string, MemberRole>> by company key, then member key */
    private array $roles = [];

    /**
     * @param  Closure(): array<string, MemberRole>  $read
     * @return array<string, MemberRole>
     */
    public function of(string $tenant, Closure $read): array
    {
        return $this->roles[$tenant] ??= $read();
    }

    public function forget(): void
    {
        $this->roles = [];
    }
}
