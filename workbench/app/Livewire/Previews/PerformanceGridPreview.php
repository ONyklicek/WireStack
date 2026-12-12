<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireTable\Columns\CheckboxColumn;
use NyonCode\WireTable\Columns\SelectColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Columns\ToggleColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Support\RecordAction;
use NyonCode\WireTable\Table;
use Workbench\App\Models\GridRow;

/**
 * A wide editable grid, the shape `Table::performanceMode()` is for: twenty
 * editable cells a row — text ×9, number ×3, a date, select ×4, toggle ×2 and a
 * checkbox — with the gesture layer, the fill handle, selection, a sticky
 * header, a pinned first column, a pinned actions column with a dropdown and a
 * row context menu all on, because those are what painting each row on a layer
 * of its own could break.
 *
 * Variants:
 *   off — the shipped default
 *   on  — the same table with performanceMode()
 *
 * `?rows=` sets the page size (100 by default, up to 500 seeded rows), read
 * once at mount, so `verify-performance-mode.mjs` can measure the same
 * interaction at 100 and at 500 rows without a page-size control in the way.
 */
class PerformanceGridPreview extends Component
{
    use WithTable;

    public string $variant = 'off';

    public int $rows = 100;

    public function mount(string $variant = 'off'): void
    {
        $this->variant = $variant;
        $this->rows = max(1, min(500, (int) request()->query('rows', '100')));
    }

    public function table(Table $table): Table
    {
        $texts = [];

        foreach (range(1, 8) as $i) {
            $texts[] = TextInputColumn::make(sprintf('c%02d', $i))->label(sprintf('Field %02d', $i));
        }

        $table
            ->model(GridRow::class)
            ->columns([
                TextColumn::make('name')->label('Line')->pinned(),
                TextInputColumn::make('note')->label('Note'),
                ...$texts,
                TextInputColumn::make('qty')->label('Qty')->numeric(),
                TextInputColumn::make('amount')->label('Amount')->numeric(),
                TextInputColumn::make('cost')->label('Cost')->numeric(),
                TextInputColumn::make('issued_at')->label('Issued')->type('date'),
                SelectColumn::make('status')
                    ->label('Status')
                    ->options(['paid' => 'Paid', 'pending' => 'Pending', 'overdue' => 'Overdue'])
                    ->searchableOptions(),
                SelectColumn::make('priority')
                    ->label('Priority')
                    ->options(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent']),
                SelectColumn::make('category')
                    ->label('Category')
                    ->options(['hardware' => 'Hardware', 'software' => 'Software', 'services' => 'Services', 'travel' => 'Travel', 'office' => 'Office']),
                SelectColumn::make('region')
                    ->label('Region')
                    ->options(['CZ' => 'CZ', 'SK' => 'SK', 'DE' => 'DE', 'AT' => 'AT', 'PL' => 'PL', 'HU' => 'HU']),
                ToggleColumn::make('active')->label('Active'),
                ToggleColumn::make('verified')->label('Verified'),
                CheckboxColumn::make('archived')->label('Archived'),
            ])
            ->gestures()
            ->fillHandle()
            ->selectable()
            ->stickyHeader()
            ->stickyActions()
            ->actions([
                Action::make('open')
                    ->label('Open')
                    ->icon('outline:eye')
                    ->requiresConfirmation()
                    ->modalHeading(fn (GridRow $row) => "Open {$row->name}")
                    ->action(fn () => null),
                // A dropdown in the row, where a row on a layer of its own could
                // trap it: the panel is teleported out of the row, so it stays
                // over the rows below it.
                ActionGroup::make([
                    Action::make('copy')->label('Copy')->icon('outline:document-duplicate')->action(fn () => null),
                    Action::make('archive')->label('Archive')->icon('outline:archive-box')->color('danger')->action(fn () => null),
                ]),
            ])
            ->recordActions([
                RecordAction::make(
                    Action::make('duplicate')
                        ->label('Duplicate')
                        ->icon('outline:document-duplicate')
                        ->requiresConfirmation()
                        ->modalHeading(fn (GridRow $row) => "Duplicate {$row->name}?")
                        ->action(fn () => null)
                )->onContextMenu(),
            ])
            ->searchable(false)
            ->paginated()
            ->perPage($this->rows)
            ->perPageOptions([$this->rows])
            ->defaultSort('id', 'asc');

        if ($this->variant === 'on') {
            $table->performanceMode();
        }

        return $table;
    }

    public function render()
    {
        return view('livewire.previews.performance-grid');
    }
}
