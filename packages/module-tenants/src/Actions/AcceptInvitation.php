<?php

declare(strict_types=1);

namespace NyonCode\WireModuleTenants\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use NyonCode\WireModuleTenants\Models\TenantInvitation;
use NyonCode\WireModuleTenants\Support\Membership;

/**
 * Join the company an invitation is for.
 *
 * Only while it is open, and only for the address it was sent to: a link
 * forwarded to somebody else is a link somebody else cannot use. Someone
 * already a member keeps the role they have. Spent once, however many
 * requests carry it at the same moment.
 */
final class AcceptInvitation
{
    /** @return Model|null The company joined, or null when this person may not use this invitation. */
    public function __invoke(TenantInvitation $invitation, Model $user): ?Model
    {
        $email = mb_strtolower((string) $user->getAttribute('email'));

        if (! $invitation->isOpen() || $email !== $invitation->email) {
            return null;
        }

        $tenant = $invitation->tenant()->first();

        if ($tenant === null) {
            return null;
        }

        return DB::transaction(static function () use ($invitation, $tenant, $user): ?Model {
            // Spent by whichever request gets here first: the update names the
            // invitation *and* that it is still open, so a second request that
            // read it open as well changes nothing and gets nothing.
            $now = now();
            $claimed = TenantInvitation::query()
                ->whereKey($invitation->getKey())
                ->whereNull('accepted_at')
                ->update(['accepted_at' => $now]);

            if ($claimed === 0) {
                return null;
            }

            $invitation->forceFill(['accepted_at' => $now])->syncOriginalAttribute('accepted_at');

            Membership::join($tenant, $user, $invitation->role);

            return $tenant;
        });
    }
}
