<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\Concerns\InteractsWithActions;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireCore\Infolists\Components\RepeatableEntry;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireCore\Infolists\Infolist;
use NyonCode\WireCore\Widgets\Concerns\WithWidgets;
use NyonCode\WireCore\Widgets\Stat;
use NyonCode\WireCore\Widgets\StatsOverviewWidget;

/*
 * Actions on display surfaces — infolist entries, section headers, repeatable
 * rows, widget headers — answer to the same rules a table action does:
 * authorize()/permission()/hidden() decide whether they are drawn AND whether a
 * call naming them runs, disabled() draws them inert and refuses the call. The
 * browser names the action; it does not get to pick one that was not offered.
 */

class DaaHost extends Component
{
    use InteractsWithActions;

    public array $ran = [];

    protected function infolistsForActions(): array
    {
        return [$this->infolist()];
    }

    public function infolist(): Infolist
    {
        $run = fn (string $name) => fn () => $this->ran[] = $name;

        return Infolist::make()
            ->record(['name' => 'Ada', 'lines' => [['sku' => 'A1', 'locked' => false], ['sku' => 'B2', 'locked' => true]]])
            ->schema([
                TextEntry::make('name')->actions([
                    Action::make('open')->label('Open')->action($run('open')),
                    Action::make('denied')->label('Denied')->authorizeUsing(fn () => false)->action($run('denied')),
                    Action::make('gated')->label('Gated')->permission('edit-things')->action($run('gated')),
                    Action::make('hiddenOne')->label('HiddenOne')->hidden()->action($run('hiddenOne')),
                    Action::make('inert')->label('Inert')->disabled()->action($run('inert')),
                ]),
                Section::make('Profile')
                    ->headerActions([
                        Action::make('sectionDenied')->label('SectionDenied')->authorizeUsing(fn () => false)->action($run('sectionDenied')),
                    ])
                    ->schema([TextEntry::make('name')]),
                RepeatableEntry::make('lines')
                    ->schema([TextEntry::make('sku')])
                    ->actions([
                        Action::make('unlock')
                            ->label('Unlock')
                            ->disabled(fn ($record) => (bool) ($record['locked'] ?? false))
                            ->action(fn ($record) => $this->ran[] = 'unlock:'.$record['sku']),
                    ]),
            ]);
    }

    protected function actionFrameCount(): int
    {
        return 0;
    }

    protected function pushActionFrame(array $frame): void {}

    protected function popActionFrame(): void {}

    protected function mountActionByName(string $name, array $arguments): void {}

    protected function actionFrameStatePath(int $depth): string
    {
        return '';
    }

    protected function getActionFrameState(int $depth, string $key, mixed $default = null): mixed
    {
        return $default;
    }

    protected function setActionFrameState(int $depth, string $key, mixed $value): void {}

    protected function readActionFrameData(int $depth): array
    {
        return [];
    }

    protected function setActionFrameData(int $depth, array $data): void {}

    protected function writeActionFrameData(int $depth, string $path, mixed $value): void {}

    protected function setHaltModalState(string $key, mixed $value): void {}

    protected function resolveActionForFrame(int $depth): array
    {
        return [null, null];
    }

    public function render(): string
    {
        return '<div>{!! $this->infolist()->toHtml() !!}</div>';
    }
}

class DaaDashboard extends Component
{
    use WithWidgets;

    public array $ran = [];

    protected function getWidgets(): array
    {
        return [
            StatsOverviewWidget::make()
                ->key('revenue')
                ->headerActions([
                    Action::make('recount')->label('Recount')->action(fn () => $this->ran[] = 'recount'),
                    Action::make('purge')->label('Purge')->authorizeUsing(fn () => false)->action(fn () => $this->ran[] = 'purge'),
                    Action::make('frozen')->label('Frozen')->disabled()->action(fn () => $this->ran[] = 'frozen'),
                ])
                ->stats([Stat::make('Total', '42')]),
        ];
    }

    public function render()
    {
        return view('wire-core::widgets.widget-grid', [
            'widgets' => $this->getVisibleWidgets(),
            'columns' => 1,
        ]);
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
});

it('draws only the infolist actions the user may run, and draws a disabled one inert', function () {
    $html = Livewire::test(DaaHost::class)->html();

    expect($html)->toContain('data-testid="infolist-action-open"')
        ->and($html)->not->toContain('infolist-action-denied')
        ->and($html)->not->toContain('infolist-action-gated')
        ->and($html)->not->toContain('infolist-action-hiddenOne')
        ->and($html)->not->toContain('infolist-action-sectionDenied')
        ->and($html)->toMatch('/<button(?=[^>]*\sdisabled\s)[^>]*data-testid="infolist-action-inert"/s')
        ->and($html)->not->toContain("callInfolistAction('inert')")
        ->and($html)->not->toContain('callInfolistAction(&#039;inert&#039;)');
});

it('refuses an infolist action call the user could not have clicked', function (string $name) {
    Livewire::test(DaaHost::class)
        ->call('callInfolistAction', $name)
        ->assertSet('ran', []);
})->with(['denied', 'gated', 'hiddenOne', 'inert', 'sectionDenied']);

it('still runs an infolist action the user may run', function () {
    Livewire::test(DaaHost::class)
        ->call('callInfolistAction', 'open')
        ->assertSet('ran', ['open']);
});

it('runs a permissioned infolist action for a user who holds the permission', function () {
    Gate::define('edit-things', fn () => true);
    $this->actingAs(new GenericUser(['id' => 1]));

    Livewire::test(DaaHost::class)
        ->assertSeeHtml('infolist-action-gated')
        ->call('callInfolistAction', 'gated')
        ->assertSet('ran', ['gated']);
});

it('judges a repeatable row action against its own row', function () {
    $component = Livewire::test(DaaHost::class);

    // Drawn live on the open row, inert on the locked one.
    expect($component->html())->toContain('callInfolistAction(&#039;unlock&#039;, 0)')
        ->and($component->html())->not->toContain('callInfolistAction(&#039;unlock&#039;, 1)');

    $component
        ->call('callInfolistAction', 'unlock', 1)
        ->assertSet('ran', [])
        ->call('callInfolistAction', 'unlock', 0)
        ->assertSet('ran', ['unlock:A1']);
});

it('draws only the widget actions the user may run and refuses a forged call', function () {
    $component = Livewire::test(DaaDashboard::class);
    $html = $component->html();

    expect($html)->toContain('widget-action-recount')
        ->and($html)->not->toContain('widget-action-purge')
        ->and($html)->toMatch('/<button(?=[^>]*\sdisabled\s)[^>]*data-testid="widget-action-frozen"/s');

    $component
        ->call('callWidgetAction', 'revenue', 'purge')
        ->call('callWidgetAction', 'revenue', 'frozen')
        ->assertSet('ran', [])
        ->call('callWidgetAction', 'revenue', 'recount')
        ->assertSet('ran', ['recount']);
});
