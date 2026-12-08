<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireTable\Columns\CheckboxColumn;
use NyonCode\WireTable\Columns\Column;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Columns\ToggleColumn;

/*
 * An editable cell's root carries no `wire:` attribute. Livewire resolves the
 * component of every element that has one when it starts, by walking back over
 * each ancestor's earlier siblings — for a cell, every row above it — so a grid
 * of editable cells cost half a second of start-up on a 104-row page. The cell
 * is ignored by the morph from its controller and keyed by its `id` instead.
 */
function startupRecord(): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 7, 'name' => 'Alice', 'active' => true, 'status' => 'open']);
    $record->exists = true;

    return $record;
}

it('keys an editable cell by its id and gives Livewire nothing to resolve', function (Column $column, string $id) {
    $html = (string) $column->renderCell(startupRecord());

    preg_match('/<div([^>]*x-data="wireEditableCell[^>]*)>/s', $html, $root);

    expect($root[1] ?? '')->toContain('id="'.$id.'"')
        ->toContain('x-ignore data-cell-deferred')
        ->not->toMatch('/\swire:[a-z]/');
})->with([
    'text input' => [fn () => TextInputColumn::make('name'), 'wc-tic-7-name'],
    'toggle' => [fn () => ToggleColumn::make('active'), 'wc-tgl-7-active'],
    'checkbox' => [fn () => CheckboxColumn::make('active'), 'wc-chk-7-active'],
    'select' => [fn () => SelectColumn::make('status')->options(['open' => 'Open']), 'wc-sel-7-status'],
]);

it('marks the cell ignored for the morph from its controller', function () {
    $js = file_get_contents(dirname(__DIR__, 3).'/core/resources/js/dropdown.js');

    expect($js)->toContain('this.$el.__livewire_ignore_self = true');
});

it('starts a deferred cell on any event made inside it, by a person or by code', function () {
    $js = file_get_contents(dirname(__DIR__, 3).'/core/resources/js/editable/deferred.js');

    expect($js)->toContain("['pointerdown', 'focusin', 'click', 'keydown', 'input', 'change']")
        // Capture phase: the cell is a component before the event reaches its controls.
        ->toContain('document.addEventListener(type, wake, true)')
        // The event's own value survives the start (a checkbox clicked from code, a field
        // filled by a script).
        ->toContain('if (control.checked !== held.checked) control.checked = held.checked');
});

it('never hands a controller the enclosing component for a cell that has not started', function () {
    $js = file_get_contents(dirname(__DIR__, 3).'/core/resources/js/editable/deferred.js');
    $fill = file_get_contents(dirname(__DIR__, 2).'/resources/js/fill/controller.js');

    expect($js)->toContain('if (! wake) return null')
        ->and($fill)->toContain('return cellState(el, { wake })')
        ->and($fill)->not->toContain('window.Alpine.$data(el)');
});
