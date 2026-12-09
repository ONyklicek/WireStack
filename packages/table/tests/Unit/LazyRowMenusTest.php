<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Foundation\View\Skeleton;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/*
 * Table::lazyRowMenus() — the row's right-click menu mounted on its first open.
 *
 * Off by default, and "off" has to mean the markup the table always drew: an
 * `x-teleport` template per row, which Alpine starts in <body> as the page
 * starts. The golden strings below are that markup byte for byte, so a change
 * to the default shape fails here before it reaches a page. On, the same panel
 * ships in an inert `<template data-record-menu-template>` the record-actions
 * controller mounts when the menu first opens; the cell-filter menu, which
 * stands aside for a row that has a menu of its own, then has to recognise
 * that template instead.
 */

class LazyRowMenusRow extends Model
{
    protected $table = 'lazy_row_menus_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class LazyRowMenusComponent extends Component
{
    use WithTable;

    public bool $mountOnOpen = false;

    public function table(Table $table): Table
    {
        return $table
            ->model(LazyRowMenusRow::class)
            ->paginated(false)
            ->cellFilterMenu()
            ->lazyRowMenus($this->mountOnOpen)
            ->columns([TextColumn::make('name')->filterable()])
            ->recordActions([
                Action::make('edit')->label('Edit')->onContextMenu(),
            ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->table }}</div>';
    }
}

beforeEach(function () {
    Schema::create('lazy_row_menus_rows', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
    });
    LazyRowMenusRow::insert([['name' => 'Alpha'], ['name' => 'Beta']]);
});

afterEach(fn () => Schema::dropIfExists('lazy_row_menus_rows'));

/** The panel scaffolding both shapes share, after the template's opening tag. */
function lazyRowMenusPanel(): string
{
    return '<div data-record-menu="'.Skeleton::slot('key').'"'
        .' class="fixed z-50 min-w-[12rem] origin-top-left rounded-lg bg-white dark:bg-gray-800 shadow-lg ring-1 ring-black/5 dark:ring-white/10 focus:outline-none"'
        .' style="display: none; left: 0; top: 0;"'
        .' role="menu"><div class="py-1 empty:hidden">'.Skeleton::slot('menu').'</div></div></template>';
}

// ─── The fluent API ──────────────────────────────────────────────

it('is off until the table asks for it', function () {
    expect(Table::make()->usesLazyRowMenus())->toBeFalse();

    $table = Table::make();
    expect($table->lazyRowMenus())->toBe($table)
        ->and($table->usesLazyRowMenus())->toBeTrue()
        ->and($table->lazyRowMenus(false)->usesLazyRowMenus())->toBeFalse();
});

// ─── The compiled panel ──────────────────────────────────────────

it('draws the teleported panel by default, byte for byte', function () {
    $table = Table::make()->recordAction(Action::make('edit')->onContextMenu());

    expect($table->getRowContextMenuSkeleton()->toHtml())
        ->toBe('<template wire:key="ctx-'.Skeleton::slot('key').'" x-teleport="body">'.lazyRowMenusPanel());
});

it('draws the same panel in an inert template when the menus are lazy', function () {
    $table = Table::make()->recordAction(Action::make('edit')->onContextMenu())->lazyRowMenus();

    expect($table->getRowContextMenuSkeleton()->toHtml())
        ->toBe('<template wire:key="ctx-'.Skeleton::slot('key').'" data-record-menu-template>'.lazyRowMenusPanel());
});

// ─── Rendered ────────────────────────────────────────────────────

it('renders an x-teleport menu per row and the matching cell-filter check by default', function () {
    $html = Livewire::test(LazyRowMenusComponent::class)->html();

    expect(substr_count($html, 'x-teleport="body"><div data-record-menu='))->toBe(2)
        ->and($html)->not->toContain('data-record-menu-template')
        ->toContain("row.querySelector(':scope > template[x-teleport]')");
});

it('renders an inert menu template per row and the matching cell-filter check when lazy', function () {
    $html = Livewire::test(LazyRowMenusComponent::class, ['mountOnOpen' => true])->html();

    expect(substr_count($html, 'data-record-menu-template><div data-record-menu='))->toBe(2)
        ->and($html)->not->toContain('x-teleport="body"><div data-record-menu=')
        ->toContain("row.querySelector(':scope > template[data-record-menu-template]')");
});

it('keeps each row its own items in the lazy template', function () {
    $html = Livewire::test(LazyRowMenusComponent::class, ['mountOnOpen' => true])->html();

    foreach (LazyRowMenusRow::query()->pluck('id') as $id) {
        expect($html)->toContain('<template wire:key="ctx-'.$id.'" data-record-menu-template><div data-record-menu="'.$id.'"');
    }

    expect(substr_count($html, 'Edit'))->toBeGreaterThanOrEqual(2);
});
