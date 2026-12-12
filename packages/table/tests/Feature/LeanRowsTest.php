<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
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

    public function table(Table $table): Table
    {
        $table->model(LrRow::class)
            ->selectable()
            ->columns([TextColumn::make('name'), TextColumn::make('amount')])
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
    });

    foreach (range(1, 4) as $i) {
        LrRow::create(['name' => "Row {$i}", 'amount' => $i * 10]);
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

    $rename = $asLean ? ['wire:click' => 'data-wire-click', 'wire:island' => 'data-wire-island', 'wire:navigate' => 'x-navigate'] : [];
    $out = [];

    foreach ((new DOMXPath($doc))->query('//tbody/tr[@data-row-key]') as $row) {
        $walk = function (DOMNode $node) use (&$walk, &$out, $rename, $asLean): void {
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
            foreach ($node->attributes as $a) {
                if ($asLean && $a->name === 'wire:key' && str_starts_with($a->value, 'act-')) {
                    continue;
                }
                $attributes[] = ($rename[$a->name] ?? $a->name).'='.trim(preg_replace('/\s+/', ' ', $a->value) ?? '');
            }
            sort($attributes);
            $out[] = '<'.$node->tagName.' '.implode(' ', $attributes);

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

    expect($inside)->toBe([])
        ->and($lean)->toContain('data-wire-click="executeTableAction(&#039;1&#039;, &#039;bump&#039;)"')
        ->toContain('data-wire-click="openActionModal(&#039;2&#039;, &#039;rename&#039;)"')
        ->toContain('data-wire-island="action-modals"');
});

it('makes the same call from a lean row', function () {
    Livewire::test(LrHost::class, ['lean' => true])
        ->call('executeTableAction', '3', 'bump');

    expect(LrRow::find(3)->amount)->toBe(31);
});
