<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireTable\Actions\SubRowActionClickResolver;
use NyonCode\WireTable\Actions\TableActionClickResolver;
use NyonCode\WireTable\Columns\ButtonColumn;
use NyonCode\WireTable\Columns\PollColumn;

/** A record whose key is text somebody else chose: a file name in an array source. */
function recordWithKey(string $key): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];

        protected $keyType = 'string';

        public $incrementing = false;
    };
    $record->forceFill(['id' => $key]);

    return $record;
}

const SCRIPT_KEY = "x');alert(1);('\"><b>";

/** What the browser hands to Alpine/Livewire: the value with its entities decoded. wire:key is not run. */
function handlers(string $html): string
{
    preg_match_all('/(?:wire:(?!key)|x-|@)[\w:.\-]*="([^"]*)"/', $html, $m);

    return html_entity_decode(implode("\n", $m[1]), ENT_QUOTES);
}

it('keeps a record key inside its string in every handler', function (string $html) {
    expect(handlers($html))->toContain('x\u0027);alert(1);(\u0027')->not->toContain("x')")
        ->and($html)->not->toContain('<b>');
})->with([
    'row action' => fn () => Action::make('edit')->render(recordWithKey(SCRIPT_KEY), new TableActionClickResolver),
    'modal row action' => fn () => Action::make('edit')->modalHeading('Edit')->render(recordWithKey(SCRIPT_KEY), new TableActionClickResolver),
    'sub-row action, child key' => fn () => Action::make('edit')->render(recordWithKey(SCRIPT_KEY), new SubRowActionClickResolver(1)),
    'sub-row action, parent key' => fn () => Action::make('edit')->render(recordWithKey('1'), new SubRowActionClickResolver(SCRIPT_KEY)),
    'button column' => fn () => (string) ButtonColumn::make('go')->action(fn () => null)->renderCell(recordWithKey(SCRIPT_KEY)),
    'button column, host method' => fn () => (string) ButtonColumn::make('go')->livewireAction('go')->renderCell(recordWithKey(SCRIPT_KEY)),
    'button column, confirmation' => fn () => (string) ButtonColumn::make('go')->action(fn () => null)->requiresConfirmation()->renderCell(recordWithKey(SCRIPT_KEY)),
    'poll column' => fn () => (string) PollColumn::make('name')->pollForever()->rowLevelPolling()->renderCell(recordWithKey(SCRIPT_KEY)),
]);

it('hands a lazy menu the key itself', function (string $key) {
    $group = ActionGroup::make([Action::make('edit'), Action::make('delete')->modalHeading('Delete')])->lazyMenu();
    $specs = (fn () => $this->buildDropdownItemSpecs(recordWithKey($key), new TableActionClickResolver))->call($group);

    expect(array_column($specs, 'method'))->toBe(['executeTableAction', 'openActionModal'])
        ->and(array_column($specs, 'args'))->toBe([[$key, 'edit'], [$key, 'delete']]);
})->with([SCRIPT_KEY, "a', 'delete", 'příloha č. 1.pdf', 'a\\b', 'a\\u0027b', 'a/b', '5']);

it('writes a plain key as before', function () {
    expect((new TableActionClickResolver)->clickHandler(Action::make('edit'), recordWithKey('a-1')))->toBe("executeTableAction('a-1', 'edit')");
});
