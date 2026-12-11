<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\DeleteAction;
use NyonCode\WireCore\Actions\EditAction;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireCore\Actions\ViewAction;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Columns\ToggleColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * A table that says `->authorize()` asks the model's policy wherever it acts on
 * a record — an inline edit (`update`), a delete (`delete`), a view (`view`) — and
 * an action that creates asks `create`. The overrides answer instead of the
 * policy. Every answer is the server's: a forged call meets the same refusal the
 * hidden button stands for.
 */
class TpeOrder extends Model
{
    protected $table = 'tpe_orders';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['paid' => 'boolean'];
}

class TpeOrderPolicy
{
    public function update(User $user, TpeOrder $order): bool
    {
        return $order->status !== 'posted';
    }

    public function delete(User $user, TpeOrder $order): bool
    {
        return $order->status === 'draft';
    }

    public function view(User $user, TpeOrder $order): bool
    {
        return $order->name !== 'Secret';
    }

    public function create(User $user): bool
    {
        return $user->getAttribute('may_create') === true;
    }
}

class TpeUser extends User
{
    protected $guarded = [];
}

class TpeHost extends Component
{
    use WithTable;

    /** @var Closure(Table): Table|null */
    public static ?Closure $configure = null;

    /** @var list<string> */
    public static array $ran = [];

    public function table(Table $table): Table
    {
        $table = $table
            ->model(TpeOrder::class)
            ->paginated(false)
            ->authorize()
            ->columns([
                TextInputColumn::make('name'),
                TextColumn::make('status')->editable(),
                ToggleColumn::make('paid'),
            ])
            ->actions([
                EditAction::make()->action(function (TpeOrder $record): void {
                    static::$ran[] = 'edit:'.$record->getKey();
                }),
                DeleteAction::make()->action(fn (TpeOrder $record) => $record->delete()),
                ViewAction::make()->action(function (TpeOrder $record): void {
                    static::$ran[] = 'view:'.$record->getKey();
                }),
                ActionGroup::make([
                    DeleteAction::make('groupedDelete')->action(fn (TpeOrder $record) => $record->delete()),
                ]),
                Action::make('archive')->recordAbility('delete')->action(function (TpeOrder $record): void {
                    static::$ran[] = 'archive:'.$record->getKey();
                }),
            ])
            ->headerActions([
                HeaderAction::make('new')->recordAbility('create')->action(function (): void {
                    static::$ran[] = 'create';
                }),
            ]);

        return static::$configure !== null ? (static::$configure)($table) : $table;
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    Schema::create('tpe_orders', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('status');
        $table->boolean('paid')->default(false);
    });

    TpeOrder::insert([
        ['id' => 1, 'name' => 'Open', 'status' => 'draft', 'paid' => false],
        ['id' => 2, 'name' => 'Posted', 'status' => 'posted', 'paid' => false],
        ['id' => 3, 'name' => 'Secret', 'status' => 'draft', 'paid' => false],
    ]);

    Gate::policy(TpeOrder::class, TpeOrderPolicy::class);

    TpeHost::$configure = null;
    TpeHost::$ran = [];

    $this->actingAs(new TpeUser(['id' => 1]));
});

afterEach(function () {
    Schema::dropIfExists('tpe_orders');
});

// ─── update ──────────────────────────────────────────────────────

it('refuses an inline edit the update policy denies, on every editable column', function (string $column, mixed $value) {
    $result = Livewire::test(TpeHost::class)->instance()->updateTableCell(2, $column, $value);

    expect($result['success'])->toBeFalse()
        ->and(TpeOrder::find(2)->only(['name', 'status', 'paid']))
        ->toBe(['name' => 'Posted', 'status' => 'posted', 'paid' => false]);
})->with([
    'a text input' => ['name', 'Changed'],
    'a plain editable column' => ['status', 'void'],
    'a toggle' => ['paid', true],
]);

it('lets the same edit through where the policy allows it', function () {
    $result = Livewire::test(TpeHost::class)->instance()->updateTableCell(1, 'name', 'Renamed');

    expect($result['success'])->toBeTrue()
        ->and(TpeOrder::find(1)->name)->toBe('Renamed');
});

it('refuses a fill over a record the update policy denies', function () {
    TpeHost::$configure = fn (Table $table) => $table->fillHandle();

    $result = Livewire::test(TpeHost::class)->instance()->fillTableCells([[
        'column' => 'name',
        'value' => 'Filled',
        'records' => ['1' => null, '2' => null],
    ]]);

    expect(TpeOrder::find(1)->name)->toBe('Filled')
        ->and(TpeOrder::find(2)->name)->toBe('Posted')
        ->and($result['results']['name']['2']['success'] ?? null)->toBeFalse();
});

it('draws the editor read-only where the update policy denies the record', function () {
    $table = Livewire::test(TpeHost::class)->instance()->getTable();
    $toggle = collect($table->getColumns())->first(fn ($c) => $c->getName() === 'paid');
    $input = collect($table->getColumns())->first(fn ($c) => $c->getName() === 'name');

    expect($toggle->isDisabled(TpeOrder::find(2)))->toBeTrue()
        ->and($toggle->isDisabled(TpeOrder::find(1)))->toBeFalse()
        ->and($input->canEdit(TpeOrder::find(2)))->toBeFalse()
        ->and($input->canEdit(TpeOrder::find(1)))->toBeTrue();
});

it('refuses an edit action the update policy denies', function () {
    Livewire::test(TpeHost::class)
        ->call('executeTableAction', '2', 'edit')
        ->call('executeTableAction', '1', 'edit');

    expect(TpeHost::$ran)->toBe(['edit:1']);
});

// ─── delete ──────────────────────────────────────────────────────

it('refuses a delete the delete policy denies, wherever the action sits', function (string $action) {
    Livewire::test(TpeHost::class)->call('executeTableAction', '2', $action);

    expect(TpeOrder::find(2))->not->toBeNull();
})->with(['delete', 'groupedDelete']);

it('deletes where the delete policy allows it', function () {
    Livewire::test(TpeHost::class)->call('executeTableAction', '1', 'delete');

    expect(TpeOrder::find(1))->toBeNull();
});

it('does not draw a delete button for a record the policy refuses', function () {
    $table = Livewire::test(TpeHost::class)->instance()->getTable();
    $delete = collect($table->getActions())->first(fn ($a) => $a instanceof DeleteAction);

    expect($delete->canExecute(TpeOrder::find(2)))->toBeFalse()
        ->and($delete->canExecute(TpeOrder::find(1)))->toBeTrue();
});

it('asks the table for an action of your own that declares the ability it exercises', function () {
    Livewire::test(TpeHost::class)
        ->call('executeTableAction', '2', 'archive')
        ->call('executeTableAction', '1', 'archive');

    expect(TpeHost::$ran)->toBe(['archive:1']);
});

// ─── view ────────────────────────────────────────────────────────

it('refuses a view action the view policy denies', function () {
    Livewire::test(TpeHost::class)
        ->call('executeTableAction', '3', 'view')
        ->call('executeTableAction', '1', 'view');

    expect(TpeHost::$ran)->toBe(['view:1']);
});

// ─── create ──────────────────────────────────────────────────────

it('refuses an action that creates when the create policy denies it', function () {
    Livewire::test(TpeHost::class)->call('executeHeaderAction', 'new');

    expect(TpeHost::$ran)->toBe([]);

    $this->actingAs(new TpeUser(['id' => 2, 'may_create' => true]));

    Livewire::test(TpeHost::class)->call('executeHeaderAction', 'new');

    expect(TpeHost::$ran)->toBe(['create']);
});

// ─── overrides ───────────────────────────────────────────────────

it('answers from the overrides instead of the policy', function () {
    TpeHost::$configure = fn (Table $table) => $table
        ->authorize(false)
        ->authorizeUpdate(fn (TpeOrder $record) => $record->getKey() === 2)
        ->authorizeDelete(false)
        ->authorizeView(fn (TpeOrder $record) => false)
        ->authorizeCreate(true);

    $test = Livewire::test(TpeHost::class);

    expect($test->instance()->updateTableCell(1, 'name', 'No')['success'])->toBeFalse()
        ->and($test->instance()->updateTableCell(2, 'name', 'Yes')['success'])->toBeTrue();

    $test->call('executeTableAction', '1', 'delete')
        ->call('executeTableAction', '1', 'view')
        ->call('executeHeaderAction', 'new');

    expect(TpeOrder::find(1))->not->toBeNull()
        ->and(TpeHost::$ran)->toBe(['create']);
});

it('changes nothing for a table that never asked for authorization', function () {
    TpeHost::$configure = fn (Table $table) => $table->authorize(false);

    $test = Livewire::test(TpeHost::class);

    expect($test->instance()->updateTableCell(2, 'name', 'Free')['success'])->toBeTrue();

    $test->call('executeTableAction', '2', 'delete');

    expect(TpeOrder::find(2))->toBeNull();
});

it('locks an editor for the inactive rule and the update rule together', function () {
    TpeHost::$configure = fn (Table $table) => $table->rowInactive(fn (TpeOrder $order) => $order->name === 'Open');

    $table = Livewire::test(TpeHost::class)->instance()->getTable();
    $toggle = collect($table->getColumns())->first(fn ($c) => $c->getName() === 'paid');

    expect($toggle->isDisabled(TpeOrder::find(1)))->toBeTrue()     // inactive
        ->and($toggle->isDisabled(TpeOrder::find(2)))->toBeTrue()  // refused by the policy
        ->and($toggle->isDisabled(TpeOrder::find(3)))->toBeFalse();
});

it('answers a write to a record that is not there before touching the value', function () {
    $result = Livewire::test(TpeHost::class)->instance()->updateTableCell(99, 'name', 'Ghost');

    expect($result)->toBe(['success' => false, 'message' => __('wire-table::messages.record_not_found')]);
});

it('takes an empty ability for none', function () {
    expect(Action::make('plain')->recordAbility('')->getRecordAbility())->toBeNull()
        ->and(DeleteAction::make()->getRecordAbility())->toBe('delete');
});
