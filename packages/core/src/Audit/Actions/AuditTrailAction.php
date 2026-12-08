<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Audit\Actions;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Audit\AuditActor;
use NyonCode\WireCore\Audit\AuditEntry;
use NyonCode\WireCore\Core\Support\Trans;

/**
 * Row action that opens a slide-over panel with the audit trail for a record.
 *
 * The panel is read-only: the record's entries, newest first, drawn by
 * `wire-core::audit.trail`, and a close button. It runs nothing, so it asks
 * nothing — no confirmation text and no submit.
 *
 * Usage:
 *   Table::make()
 *       ->actions([
 *           AuditTrailAction::make(),
 *       ])
 *
 * @phpstan-consistent-constructor
 */
class AuditTrailAction extends Action
{
    public function __construct(string $name = 'auditTrail')
    {
        parent::__construct($name);

        $this->label(Trans::get('wire-core::audit.trail_label'))
            ->icon('clock')
            ->color('gray')
            ->slideOver()
            ->modalHeading(Trans::get('wire-core::audit.trail_heading'))
            ->modalWidth('lg')
            ->stickyHeader()
            ->modalCancelActionLabel(Trans::get('wire-core::actions.confirm_close'))
            ->modalContent(fn (mixed $record): View => view('wire-core::audit.trail', [
                'entries' => $this->getTrailEntries($record),
            ]));
    }

    public static function make(string $name = 'auditTrail'): static
    {
        return new static($name);
    }

    /**
     * The record's audit entries, newest first, with who made each one.
     *
     * Read from the configured `wire-core.audit.model`, the model the logger
     * writes, so an application that swapped it reads its own rows back.
     *
     * @return Collection<int, AuditEntry>
     */
    public function getTrailEntries(mixed $record): Collection
    {
        if (! $record instanceof Model) {
            return new Collection;
        }

        /** @var class-string<AuditEntry> $model */
        $model = config('wire-core.audit.model', AuditEntry::class);

        // Who made each entry, in one query rather than one per entry — and
        // only where the user model exists: core's default names
        // `App\Models\User`, which a package install may not have, and a
        // relation over a missing class fatals.
        return $model::query()
            ->forRecord($record)
            ->when(AuditActor::available(), static fn ($query) => $query->with('user'))
            ->latest('created_at')
            ->latest((new $model)->getKeyName())
            ->get();
    }
}
