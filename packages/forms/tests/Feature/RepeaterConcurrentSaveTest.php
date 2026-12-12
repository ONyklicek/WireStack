<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\Runtime\StaleModelException;
use NyonCode\WireForms\Forms\WithForms;

/*
 * Two people editing the lines of one order. The form was filled when the page
 * opened; between that and the save, someone else changed the lines. The save
 * may write what this user changed and nothing else: a line the other person
 * deleted is not brought back, a line they added is not thrown away, and — when
 * the form locks — a line they edited is not overwritten with what this user
 * read before they edited it.
 */

class RconOrder extends Model
{
    protected $table = 'rcon_orders';

    protected $guarded = [];

    public function lines(): HasMany
    {
        return $this->hasMany(RconLine::class, 'order_id');
    }
}

class RconLine extends Model
{
    protected $table = 'rcon_lines';

    protected $guarded = [];
}

class RconHost extends Component
{
    use WithForms;

    public int $orderId;

    public bool $locks = false;

    public bool $conflict = false;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        $form = $form
            ->model(RconOrder::findOrFail($this->orderId))
            ->statePath('data')
            ->schema([
                TextInput::make('reference'),
                Repeater::make('lines')->relationship('lines')->schema([
                    TextInput::make('label')->required(),
                ]),
            ]);

        return $this->locks ? $form->optimisticLock() : $form;
    }

    public function mount(): void
    {
        $order = RconOrder::with('lines')->findOrFail($this->orderId);

        $this->form->fill([
            'reference' => $order->reference,
            'lines' => $order->lines->map(fn (RconLine $line): array => [
                'id' => $line->id,
                'label' => $line->label,
            ])->all(),
        ]);
    }

    public function save(): void
    {
        try {
            $this->form->save();
        } catch (StaleModelException) {
            $this->conflict = true;
        }
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    Schema::create('rcon_orders', function (Blueprint $t) {
        $t->id();
        $t->string('reference')->nullable();
        $t->timestamps();
    });
    Schema::create('rcon_lines', function (Blueprint $t) {
        $t->id();
        $t->foreignId('order_id');
        $t->string('label');
        $t->timestamps();
    });
});

afterEach(function () {
    Carbon::setTestNow();
    Schema::dropIfExists('rcon_lines');
    Schema::dropIfExists('rcon_orders');
});

function rconOrder(string ...$labels): RconOrder
{
    $order = RconOrder::create(['reference' => 'R-1']);

    foreach ($labels as $label) {
        $order->lines()->create(['label' => $label]);
    }

    return $order;
}

/** @return array<int, string> */
function rconLabels(RconOrder $order): array
{
    return $order->lines()->orderBy('id')->pluck('label')->all();
}

it('does not re-create a line someone else deleted after the form was opened', function () {
    $order = rconOrder('One', 'Two', 'Three');
    $three = $order->lines()->where('label', 'Three')->firstOrFail();

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id]);

    // The other user removes line three.
    $three->delete();

    $page->set('data.lines.0.label', 'One (edited)')
        ->call('save')
        ->assertSet('conflict', true);

    // Nothing of this save landed: line three stays deleted and line one keeps
    // the label the database had, because the save was refused as a whole.
    expect(rconLabels($order))->toBe(['One', 'Two'])
        ->and(RconLine::query()->whereKey($three->id)->exists())->toBeFalse();
});

it('keeps a line someone else added after the form was opened', function () {
    $order = rconOrder('One', 'Two');

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id]);

    // The other user adds a line this page has never seen.
    $order->lines()->create(['label' => 'Added elsewhere']);

    // This user edits line one only.
    $page->set('data.lines.0.label', 'One (edited)')
        ->call('save')
        ->assertSet('conflict', false);

    expect(rconLabels($order))->toBe(['One (edited)', 'Two', 'Added elsewhere']);
});

it('still deletes the lines this user removed', function () {
    $order = rconOrder('One', 'Two', 'Three');

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id]);

    $order->lines()->create(['label' => 'Added elsewhere']);

    $page->call('removeRepeaterItem', 'data.lines', 1)
        ->call('save')
        ->assertSet('conflict', false);

    expect(rconLabels($order))->toBe(['One', 'Three', 'Added elsewhere']);
});

it('refuses a submitted key that matches no line of this record', function () {
    $order = rconOrder('One');
    $other = rconOrder('Foreign');
    $foreign = $other->lines()->firstOrFail();

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id]);

    $page->set('data.lines.1', ['id' => $foreign->id, 'label' => 'Stolen'])
        ->call('save')
        ->assertSet('conflict', true);

    expect(rconLabels($order))->toBe(['One'])
        ->and($foreign->fresh()->label)->toBe('Foreign');
});

it('with a lock, refuses to overwrite a line someone else edited', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $order = rconOrder('One', 'Two');

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id, 'locks' => true]);

    Carbon::setTestNow('2026-01-01 10:05:00');
    $order->lines()->where('label', 'Two')->firstOrFail()->update(['label' => 'Two (theirs)']);

    $page->set('data.lines.0.label', 'One (mine)')
        ->call('save')
        ->assertSet('conflict', true);

    expect(rconLabels($order))->toBe(['One', 'Two (theirs)']);
});

it('with a lock, refuses to delete a line someone else edited', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $order = rconOrder('One', 'Two');

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id, 'locks' => true]);

    Carbon::setTestNow('2026-01-01 10:05:00');
    $order->lines()->where('label', 'Two')->firstOrFail()->update(['label' => 'Two (theirs)']);

    $page->call('removeRepeaterItem', 'data.lines', 1)
        ->call('save')
        ->assertSet('conflict', true);

    expect(rconLabels($order))->toBe(['One', 'Two (theirs)']);
});

it('without a lock, a line edit made elsewhere is overwritten as before', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $order = rconOrder('One', 'Two');

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id]);

    Carbon::setTestNow('2026-01-01 10:05:00');
    $order->lines()->where('label', 'Two')->firstOrFail()->update(['label' => 'Two (theirs)']);

    $page->call('save')->assertSet('conflict', false);

    expect(rconLabels($order))->toBe(['One', 'Two']);
});

it('keeps the identity of a line it created when the page saves again', function () {
    $order = rconOrder('One');

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id])
        ->call('addRepeaterItem', 'data.lines')
        ->set('data.lines.1.label', 'Two')
        ->call('save')
        ->assertSet('conflict', false);

    $created = $order->lines()->where('label', 'Two')->firstOrFail();

    // The edit page stays on the record; the form now holds the new line's key.
    expect($page->get('data.lines.1.id'))->toBe($created->id);

    $page->set('data.lines.1.label', 'Two (again)')
        ->call('save')
        ->assertSet('conflict', false);

    expect($order->lines()->pluck('id', 'label')->all())
        ->toBe(['One' => $order->lines()->where('label', 'One')->value('id'), 'Two (again)' => $created->id]);
});

it('with a lock, a second save of its own lines is not a conflict', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $order = rconOrder('One');

    $page = Livewire::test(RconHost::class, ['orderId' => $order->id, 'locks' => true]);

    Carbon::setTestNow('2026-01-01 10:01:00');
    $page->set('data.lines.0.label', 'First')->call('save')->assertSet('conflict', false);

    Carbon::setTestNow('2026-01-01 10:02:00');
    $page->set('data.lines.0.label', 'Second')->call('save')->assertSet('conflict', false);

    expect(rconLabels($order))->toBe(['Second']);
});

it('removes every unlisted line when the form was not filled from its record', function () {
    $order = rconOrder('One', 'Two');
    $two = $order->lines()->where('label', 'Two')->firstOrFail();

    // model() after fill(): nothing was captured, so the submitted list is the
    // whole relation, as it always was.
    Form::make()
        ->schema([Repeater::make('lines')->relationship('lines')->schema([TextInput::make('label')])])
        ->fill(['lines' => [['id' => $two->id, 'label' => 'Two']]])
        ->model($order)
        ->save();

    expect(rconLabels($order))->toBe(['Two']);
});
