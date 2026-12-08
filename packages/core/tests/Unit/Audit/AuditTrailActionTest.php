<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Audit\Actions\AuditTrailAction;
use NyonCode\WireCore\Audit\AuditEntry;

// ─── Factory ─────────────────────────────────────────────────────────────────

it('can be created via static make()', function () {
    $action = AuditTrailAction::make();

    expect($action)->toBeInstanceOf(AuditTrailAction::class)
        ->and($action)->toBeInstanceOf(Action::class)
        ->and($action->getName())->toBe('auditTrail');
});

it('can be created with custom name', function () {
    $action = AuditTrailAction::make('history');

    expect($action->getName())->toBe('history');
});

// ─── Default Configuration ───────────────────────────────────────────────────

it('is configured as slide-over', function () {
    $action = AuditTrailAction::make();

    expect($action->isSlideOver())->toBeTrue();
});

it('has modal enabled', function () {
    $action = AuditTrailAction::make();

    expect($action->hasModal())->toBeTrue();
});

it('uses gray color', function () {
    $action = AuditTrailAction::make();

    expect($action->getColor())->toBe('gray');
});

it('uses clock icon', function () {
    $action = AuditTrailAction::make();

    expect($action->getIcon())->toBe('clock');
});

it('uses lg modal width', function () {
    $action = AuditTrailAction::make();

    expect($action->getModalWidth())->toBe('lg');
});

// ─── The trail itself ────────────────────────────────────────────────────────
//
// Regression: the action set a heading on a slide-over and nothing to put in
// it, which the modal runtime reads as a bare confirmation — so "Audit Trail"
// opened onto "Are you sure you want to perform this action?" and a Confirm
// button, and the record's history was nowhere.

class AtaOrder extends Model
{
    protected $table = 'ata_orders';

    protected $guarded = [];

    public $timestamps = false;
}

class AtaUser extends Model
{
    protected $table = 'ata_users';

    protected $guarded = [];

    public $timestamps = false;
}

/** One stored entry for a record, `$minutesAgo` in the past. */
function ataEntry(Model $record, string $event, array $old, array $new, int $minutesAgo, ?int $userId = null): AuditEntry
{
    return AuditEntry::query()->create([
        'event' => $event,
        'auditable_type' => $record->getMorphClass(),
        'auditable_id' => (string) $record->getKey(),
        'user_id' => $userId === null ? null : (string) $userId,
        'old_values' => $old,
        'new_values' => $new,
        'created_at' => now()->subMinutes($minutesAgo),
    ]);
}

describe('the trail it shows', function () {
    beforeEach(function () {
        foreach (['audit_logs', 'ata_orders', 'ata_users'] as $table) {
            Schema::dropIfExists($table);
        }

        (require dirname(__DIR__, 3).'/database/migrations/create_audit_logs_table.php')->up();
        Schema::create('ata_orders', fn (Blueprint $table) => $table->id());
        Schema::create('ata_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        config()->set('wire-core.audit.user_model', AtaUser::class);
    });

    afterEach(function () {
        foreach (['audit_logs', 'ata_orders', 'ata_users'] as $table) {
            Schema::dropIfExists($table);
        }
    });

    it('is a read-only slide-over: no question, no submit, a close button', function () {
        $action = AuditTrailAction::make();
        $config = $action->getModalConfig();

        expect($action->hasModalContent())->toBeTrue()
            ->and($action->isConfirmationRequired())->toBeFalse()
            ->and($action->isReadOnlyModal())->toBeTrue()
            ->and($action->getModalDescription())->toBeNull()
            ->and($config['isConfirmation'])->toBeFalse()
            ->and($config['isReadOnly'])->toBeTrue()
            ->and($config['cancelLabel'])->toBe(__('wire-core::actions.confirm_close'));
    });

    it('reads the record\'s own entries, newest first', function () {
        $order = AtaOrder::create();
        $other = AtaOrder::create();

        ataEntry($order, 'created', [], ['status' => 'draft'], 30);
        ataEntry($order, 'updated', ['status' => 'draft'], ['status' => 'sent'], 10);
        ataEntry($other, 'updated', ['status' => 'draft'], ['status' => 'void'], 5);
        ataEntry($order, 'updated', ['status' => 'sent'], ['status' => 'paid'], 1);

        $entries = AuditTrailAction::make()->getTrailEntries($order);

        expect($entries)->toHaveCount(3)
            ->and($entries->pluck('new_values.status')->all())->toBe(['paid', 'sent', 'draft']);
    });

    it('reads from the configured audit model', function () {
        $order = AtaOrder::create();
        ataEntry($order, 'created', [], ['status' => 'draft'], 1);

        config()->set('wire-core.audit.model', AtaAuditEntry::class);

        expect(AuditTrailAction::make()->getTrailEntries($order)->first())->toBeInstanceOf(AtaAuditEntry::class);
    });

    it('has no entries without a record', function () {
        expect(AuditTrailAction::make()->getTrailEntries(null))->toBeEmpty()
            ->and(AuditTrailAction::make()->getTrailEntries(['id' => 1]))->toBeEmpty();
    });

    it('draws the record\'s history in the trail view', function () {
        $order = AtaOrder::create();
        $user = AtaUser::create(['name' => 'Ada Lovelace']);

        ataEntry($order, 'created', [], ['status' => 'draft'], 30, $user->id);
        ataEntry($order, 'updated', ['status' => 'draft'], ['status' => 'sent'], 1);

        $html = AuditTrailAction::make()->getModalContent($order)->toHtml();

        expect($html)->toContain('Ada Lovelace')
            ->toContain(__('wire-core::audit.event_created'))
            ->toContain(__('wire-core::audit.event_updated'))
            ->toContain('sent')
            ->toContain(__('wire-core::audit.system'))
            ->not->toContain(__('wire-core::audit.no_entries'));
    });

    it('says the record has no history yet', function () {
        $html = AuditTrailAction::make()->getModalContent(AtaOrder::create())->toHtml();

        expect($html)->toContain(__('wire-core::audit.no_entries'));
    });
});

class AtaAuditEntry extends AuditEntry {}

describe('without a user model', function () {
    beforeEach(function () {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('ata_orders');
        (require dirname(__DIR__, 3).'/database/migrations/create_audit_logs_table.php')->up();
        Schema::create('ata_orders', fn (Blueprint $table) => $table->id());

        // The default, and absent here as in a fresh package install.
        config()->set('wire-core.audit.user_model', 'App\\Models\\User');
    });

    afterEach(function () {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('ata_orders');
    });

    it('still draws the trail, keeping each actor\'s key', function () {
        $order = AtaOrder::create();
        ataEntry($order, 'updated', ['status' => 'draft'], ['status' => 'sent'], 1, 7);
        ataEntry($order, 'created', [], ['status' => 'draft'], 5);

        $html = AuditTrailAction::make()->getModalContent($order)->toHtml();

        expect($html)->toContain(__('wire-core::audit.unknown_user').' #7')
            ->toContain(__('wire-core::audit.system'))
            ->toContain('sent');
    });
});
