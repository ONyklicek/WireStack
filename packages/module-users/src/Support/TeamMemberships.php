<?php

declare(strict_types=1);

namespace NyonCode\WireModuleUsers\Support;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Core\Tenancy\CurrentTenant;

/**
 * The teams a person belongs to, read once a request.
 *
 * The users list asks the viewer's teams once per action per row — "which team
 * am I in", "is this row in it" — and every one of those was a query. Bound as
 * a scoped instance, so it lives for one request (or one job) and no longer;
 * keyed by the company being worked in as well as the person, because a
 * team's relation follows the company; and forgotten by {@see Teams} on every
 * membership change it makes.
 */
final class TeamMemberships
{
    /** @var array<string, Collection<int, Model>> */
    private array $teams = [];

    /**
     * @param  Closure(): Collection<int, Model>  $read
     * @return Collection<int, Model>
     */
    public function of(Model $user, Closure $read): Collection
    {
        $key = $user->getMorphClass().'|'.$user->getKey().'|'.app(CurrentTenant::class)->key();

        return $this->teams[$key] ??= $read();
    }

    public function forget(): void
    {
        $this->teams = [];
    }
}
