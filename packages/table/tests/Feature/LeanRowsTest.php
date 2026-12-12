<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireTable\Actions\DelegatedTableActionClickResolver;
use NyonCode\WireTable\Actions\TableActionClickResolver;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Support\RecordAction;
use NyonCode\WireTable\Table;

/**
 * `Table::leanRows()`: the same table, with the calls in its rows as data.
 *
 * The browser half — that the page's listener makes the same calls — is the
 * `verify-lean-rows` driver. This is the markup half: the lean table is the
 * classic one with the call attributes renamed and the per-action morph keys
 * gone, and nothing inside a row but the row keeps a `wire:` attribute.
 */
/** What HTML stored in a record could carry: the attributes, a guessed seal. */
const LR_FORGED = '<span data-testid="forged" data-wire-action="bump" data-wire-record="1" data-wire-seal="0000000000" data-wire-modal>x</span>';

class LrRow extends Model
{
    protected $table = 'lr_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class LrHost extends Component
{
    use WithTable;

    public ?bool $lean = null;

    public int $perPage = 10;

    public function table(Table $table): Table
    {
        $table->model(LrRow::class)
            ->perPage($this->perPage)
            ->selectable()
            ->columns([TextColumn::make('name'), TextColumn::make('amount'), TextColumn::make('note')->html()])
            ->recordUrl(fn (LrRow $r) => '/rows/'.$r->getKey())
            ->actions([
                Action::make('open')->label('Open')->url(fn (LrRow $r) => '/rows/'.$r->getKey().'/open'),
                Action::make('bump')->label('Bump')->action(fn (LrRow $record) => $record->increment('amount')),
                Action::make('rename')->label('Rename')
                    ->form(fn () => [TextInput::make('name')])
                    ->action(fn (LrRow $record, array $data) => $record->update($data)),
                ActionGroup::make([
                    Action::make('halve')->label('Halve')->action(fn () => null),
                    Action::make('visit')->label('Visit')->url(fn (LrRow $r) => '/rows/'.$r->getKey().'/visit'),
                    Action::make('locked')->label('Locked')->disabled(),
                ]),
            ])
            ->recordActions([RecordAction::make('bump')->onContextMenu()]);

        if ($this->lean !== null) {
            $table->leanRows($this->lean);
        }

        return $table;
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('lr_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->integer('amount')->default(0);
        $t->string('note')->nullable();
    });

    foreach (range(1, 4) as $i) {
        LrRow::create(['name' => "Row {$i}", 'amount' => $i * 10, 'note' => LR_FORGED]);
    }
});

afterEach(fn () => Schema::dropIfExists('lr_rows'));

/**
 * The page's rows as elements with sorted attributes; `$asLean` maps the
 * classic attributes onto the lean names.
 *
 * @return list<string>
 */
function lrRows(string $html, bool $asLean = false): array
{
    $doc = new DOMDocument;
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    // What carries the call — `wire:click`/`wire:island` on a classic row, the
    // table's data on a lean one — is compared apart; the rest must match.
    $rename = $asLean ? ['wire:navigate' => 'x-navigate'] : [];
    $isCall = fn (string $name): bool => str_starts_with($name, 'wire:click') || $name === 'wire:island'
        || in_array($name, ['data-wire-action', 'data-wire-record', 'data-wire-seal', 'data-wire-modal'], true);
    $out = [];

    foreach ((new DOMXPath($doc))->query('//tbody/tr[@data-row-key]') as $row) {
        $walk = function (DOMNode $node) use (&$walk, &$out, $rename, $asLean, $isCall): void {
            if ($node instanceof DOMText) {
                $text = trim(preg_replace('/\s+/', ' ', $node->textContent) ?? '');
                if ($text !== '') {
                    $out[] = '#'.$text;
                }

                return;
            }

            if (! $node instanceof DOMElement) {
                return;
            }

            $attributes = [];
            $call = false;
            foreach ($node->attributes as $a) {
                if ($asLean && $a->name === 'wire:key' && str_starts_with($a->value, 'act-')) {
                    continue;
                }
                // A forged copy in a cell keeps its attributes: it is content.
                if ($isCall($a->name) && $node->getAttribute('data-testid') !== 'forged') {
                    $call = true;

                    continue;
                }
                $attributes[] = ($rename[$a->name] ?? $a->name).'='.trim(preg_replace('/\s+/', ' ', $a->value) ?? '');
            }
            sort($attributes);
            $out[] = '<'.$node->tagName.' '.implode(' ', $attributes).($call ? ' @call' : '');

            foreach ($node->childNodes as $child) {
                $walk($child);
            }
        };
        $walk($row);
    }

    return $out;
}

it('is off unless asked for, per table or for the project', function () {
    expect((new Table)->usesLeanRows())->toBeFalse()
        ->and((new Table)->getRowActionClick())->toBeInstanceOf(TableActionClickResolver::class)
        ->and((new Table)->leanRows()->usesLeanRows())->toBeTrue()
        ->and((new Table)->leanRows()->getRowActionClick())->toBeInstanceOf(DelegatedTableActionClickResolver::class);

    config()->set('wire-table.defaults.lean_rows', true);

    expect((new Table)->usesLeanRows())->toBeTrue()
        ->and((new Table)->leanRows(false)->usesLeanRows())->toBeFalse();
});

it('renders the classic rows unchanged by default', function () {
    $default = Livewire::test(LrHost::class)->html();
    $off = Livewire::test(LrHost::class, ['lean' => false])->html();

    expect(lrRows($default))->toBe(lrRows($off))
        ->and($default)->toContain('wire:click="executeTableAction(&#039;1&#039;, &#039;bump&#039;)"');
});

it('renders lean rows as the classic ones with the calls as data', function () {
    $classic = Livewire::test(LrHost::class, ['lean' => false])->html();
    $lean = Livewire::test(LrHost::class, ['lean' => true])->html();

    expect(lrRows($lean))->not->toBeEmpty()->toBe(lrRows($classic, asLean: true));
});

it('leaves no wire attribute inside a lean row but its own morph keys', function () {
    $lean = Livewire::test(LrHost::class, ['lean' => true])->html();

    $doc = new DOMDocument;
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>'.$lean, LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $inside = [];
    foreach ((new DOMXPath($doc))->query('//tbody/tr[@data-row-key]//*') as $el) {
        foreach ($el->attributes as $a) {
            // The row's own morph keys — selection cell, expander, context menu — stay.
            if (str_starts_with($a->name, 'wire:') && ! ($a->name === 'wire:key' && preg_match('/^(sel|exp|ctx)-/', $a->value))) {
                $inside[] = $a->name.'='.$a->value;
            }
        }
    }

    $seal = Livewire::test(LrHost::class, ['lean' => true])->instance()->getTable()->getLeanRowSeal();

    expect($inside)->toBe([])
        ->and($lean)->toMatch('/data-wire-action="bump" data-wire-record="1" data-wire-seal="[0-9a-f]{20}"/')
        ->toMatch('/data-wire-action="rename" data-wire-record="2" data-wire-seal="[0-9a-f]{20}" data-wire-modal/');
});

it('names no method and no argument list in a lean row', function () {
    $lean = Livewire::test(LrHost::class, ['lean' => true])->html();

    // The listener picks the method from a fixed pair; the page only says which
    // action, which row, and whether it opens a modal.
    expect($lean)->not->toContain('data-wire-click')
        ->not->toMatch('/data-wire-[a-z]+="[^"]*(executeTableAction|openActionModal|\$wire|\$set|call\()/');
});

it('seals its rows per mount, with nothing a stored cell could know', function () {
    $one = Livewire::test(LrHost::class, ['lean' => true]);
    $two = Livewire::test(LrHost::class, ['lean' => true]);

    $sealOne = $one->instance()->getTable()->getLeanRowSeal();
    $sealTwo = $two->instance()->getTable()->getLeanRowSeal();

    expect($sealOne)->not->toBe($sealTwo)
        ->and($sealOne)->toBe(substr(hash_hmac('sha256', 'wire-table.lean-rows||'.$one->id(), (string) config('app.key')), 0, 20))
        // The table registers its seal from an x-init of its own, which no
        // sanitized HTML carries; its rows carry the same one.
        ->and($one->html())->toMatch('/x-init="\(window\.__wireLeanRowSeals \?\?= \{\}\)\[\$wire\.\$id\] = [^"]*'.$sealOne.'/')
        ->toContain('data-wire-seal="'.$sealOne.'"')
        // The forged copy in the note column is drawn as content, with its guess.
        ->toContain('data-testid="forged"')
        ->toContain('data-wire-seal="0000000000"');
});

it('refuses a seal from another mount of the same table in the same session', function () {
    $session = app('session.store');
    $session->setId(str_repeat('a', 40));
    $session->start();

    $earlier = Livewire::test(LrHost::class, ['lean' => true]);
    $now = Livewire::test(LrHost::class, ['lean' => true]);
    $seal = $now->instance()->getTable()->getLeanRowSeal();

    // A seal copied off an earlier page in this session is not this page's.
    expect($earlier->instance()->getTable()->getLeanRowSeal())->not->toBe($seal)
        ->and($seal)->toBe(substr(hash_hmac('sha256', 'wire-table.lean-rows|'.$session->getId().'|'.$now->id(), (string) config('app.key')), 0, 20))
        // Within one mount it holds: an update and a page change keep it.
        ->and($now->call('setPage', 1)->instance()->getTable()->getLeanRowSeal())->toBe($seal);

    // The same mount id under another visitor's session is sealed differently.
    $session->setId(str_repeat('b', 40));

    expect($now->instance()->getTable()->getLeanRowSeal())->not->toBe($seal);
});

it('refuses a lean row call for a record that is not on the page', function () {
    $host = Livewire::test(LrHost::class, ['lean' => true, 'perPage' => 2]);

    // Row 3 exists and may be bumped, but the page shows rows 1 and 2.
    $host->call('executeTableAction', '3', 'bump');
    $host->call('openActionModal', '3', 'rename');

    expect(LrRow::find(3)->amount)->toBe(30)
        ->and($host->instance()->tableState->get('modal.actions', []))->toBe([]);

    // On its own page it runs as it always did.
    $host->call('setPage', 2)->call('executeTableAction', '3', 'bump');

    expect(LrRow::find(3)->amount)->toBe(31);
});

it('leaves a classic table and an action\'s own server calls alone', function () {
    // The classic table answers an off-page key as before: the record's own
    // checks decide, not the page.
    Livewire::test(LrHost::class, ['lean' => false, 'perPage' => 2])
        ->call('executeTableAction', '3', 'bump');

    expect(LrRow::find(3)->amount)->toBe(31);

    // Code on the server is not a browser call, and the hook does not see it.
    $host = Livewire::test(LrHost::class, ['lean' => true, 'perPage' => 2]);
    $host->instance()->executeTableAction('4', 'bump');

    expect(LrRow::find(4)->amount)->toBe(41);
});

it('answers a sub-row key by the page its parent is on', function () {
    $host = Livewire::test(LrHost::class, ['lean' => true, 'perPage' => 2])->instance();
    $refused = false;

    $host->callInteractsWithTableActions('executeTableAction', ['3~sub~x', 'bump'], function () use (&$refused) {
        $refused = true;
    });
    expect($refused)->toBeTrue();

    $refused = false;
    $host->callInteractsWithTableActions('executeTableAction', ['1~sub~x', 'bump'], function () use (&$refused) {
        $refused = true;
    });
    $host->callInteractsWithTableActions('sortTable', ['3'], function () use (&$refused) {
        $refused = true;
    });
    expect($refused)->toBeFalse();
});

it('keeps classic rows free of the seal and its listener', function () {
    $classic = Livewire::test(LrHost::class, ['lean' => false])->html();

    expect($classic)->not->toContain('__wireLeanRowSeals')
        ->not->toMatch('/data-wire-seal="[0-9a-f]{20}"/');
});

it('makes the same call from a lean row', function () {
    Livewire::test(LrHost::class, ['lean' => true])
        ->call('executeTableAction', '3', 'bump');

    expect(LrRow::find(3)->amount)->toBe(31);
});

it('leaves an action without a row to wire:click', function () {
    $resolver = (new Table)->leanRows()->getRowActionClick();

    expect($resolver->delegatedAttributes(Action::make('bump'), null))->toBeNull()
        ->and(Action::make('bump')->label('Bump')->render(null, $resolver))->toContain('wire:click="executeTableAction(&#039;&#039;, &#039;bump&#039;)"');
});

it('keeps its call hook out of the browser\'s reach', function () {
    Livewire::test(LrHost::class, ['lean' => true])
        ->call('callInteractsWithTableActions', 'executeTableAction', ['1', 'bump'], null);
})->throws(MethodNotFoundException::class);
