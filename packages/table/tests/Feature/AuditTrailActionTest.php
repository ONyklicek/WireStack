<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Audit\Actions\AuditTrailAction;
use NyonCode\WireCore\Audit\AuditEntry;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/**
 * The audit trail, opened from a table row the way the docs show it.
 *
 * Regression: the slide-over opened onto "Are you sure you want to perform this
 * action?" with Cancel and Confirm, and none of the record's history. The
 * action gave the modal a heading and nothing to show, which the modal runtime
 * reads as a bare confirmation.
 */
class AtrInvoice extends Model
{
    protected $table = 'atr_invoices';

    protected $guarded = [];

    public $timestamps = false;
}

class AtrUser extends Model
{
    protected $table = 'atr_users';

    protected $guarded = [];

    public $timestamps = false;
}

class AtrComponent extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(AtrInvoice::class)
            ->paginated(false)
            ->columns([TextColumn::make('number')])
            ->actions([AuditTrailAction::make()]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    foreach (['audit_logs', 'atr_invoices', 'atr_users'] as $table) {
        Schema::dropIfExists($table);
    }

    (require dirname(__DIR__, 3).'/core/database/migrations/create_audit_logs_table.php')->up();
    Schema::create('atr_invoices', function (Blueprint $table) {
        $table->id();
        $table->string('number');
    });
    Schema::create('atr_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    config()->set('wire-core.audit.user_model', AtrUser::class);
});

afterEach(function () {
    foreach (['audit_logs', 'atr_invoices', 'atr_users'] as $table) {
        Schema::dropIfExists($table);
    }
});

it('opens the row\'s history in a read-only slide-over', function () {
    $invoice = AtrInvoice::create(['number' => 'INV-001']);
    $other = AtrInvoice::create(['number' => 'INV-002']);
    $user = AtrUser::create(['name' => 'Grace Hopper']);

    foreach ([['created', [], 'draft', 30], ['updated', ['status' => 'draft'], 'sent', 20], ['updated', ['status' => 'sent'], 'paid', 10]] as [$event, $old, $status, $ago]) {
        AuditEntry::query()->create([
            'event' => $event,
            'auditable_type' => $invoice->getMorphClass(),
            'auditable_id' => (string) $invoice->getKey(),
            'user_id' => (string) $user->getKey(),
            'old_values' => $old,
            'new_values' => ['status' => $status],
            'created_at' => now()->subMinutes($ago),
        ]);
    }

    AuditEntry::query()->create([
        'event' => 'updated',
        'auditable_type' => $other->getMorphClass(),
        'auditable_id' => (string) $other->getKey(),
        'old_values' => ['status' => 'draft'],
        'new_values' => ['status' => 'void'],
    ]);

    Livewire::test(AtrComponent::class)
        ->call('openActionModal', (string) $invoice->getKey(), 'auditTrail')
        ->assertSee(__('wire-core::audit.trail_heading'))
        ->assertSee('Grace Hopper')
        ->assertSee(__('wire-core::audit.event_created'))
        ->assertSee(__('wire-core::audit.event_updated'))
        ->assertSee('paid')
        // Drawn as markup, not printed as escaped text: one timestamp per entry.
        ->assertSeeHtml('<time')
        ->assertDontSee('&lt;time', false)
        // Another row's history stays with that row.
        ->assertDontSee('void')
        // Nothing to confirm and nothing to submit: a close button only.
        ->assertDontSee(__('wire-core::actions.confirm_description'))
        ->assertDontSeeHtml('data-testid="modal-submit"')
        ->assertSeeHtml('data-testid="modal-cancel"')
        ->assertSee(__('wire-core::actions.confirm_close'));
});

it('says so when the row has no history yet', function () {
    $invoice = AtrInvoice::create(['number' => 'INV-003']);

    Livewire::test(AtrComponent::class)
        ->call('openActionModal', (string) $invoice->getKey(), 'auditTrail')
        ->assertSee(__('wire-core::audit.no_entries'))
        ->assertDontSeeHtml('data-testid="modal-submit"');
});
