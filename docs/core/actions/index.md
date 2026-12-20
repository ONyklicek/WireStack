---
order: 10
summary: "The four action classes, what each callback receives, and the fluent surface they all share."
---

# Actions

An action is a declared button with a callback behind it: `Action` for one
record, `BulkAction` for a selection, `HeaderAction` for neither, and
`ActionGroup` to fold several into a dropdown. All of them extend `BaseAction`,
so what you learn here holds wherever a button is drawn — a table row, a header,
an infolist, a page, or a component of your own.

## Action Types

| Class | Use Case | Callback Receives |
|-------|----------|-------------------|
| `Action` | Row action — single record | `fn (Model $record, array $data)` |
| `BulkAction` | Selected records | `fn (Collection $records, array $data)` |
| `HeaderAction` | Table header — no record context | `fn (array $data)` |
| `ActionGroup` | Groups actions into a dropdown | — |

All extend `BaseAction` and share the same fluent API for label, icon, color, size, modal, lifecycle.

A plain action, a preset and a preset with its label and colour changed, side by side:

```php
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\DeleteAction;
use NyonCode\WireCore\Actions\ViewAction;

$actions = [
    Action::make('create')->label('New action')->icon('plus')->color('primary'),
    ViewAction::make()->label('Inspect')->outlined(),
    DeleteAction::make()->action(fn ($record) => $record->delete())->label('Archive')->color('danger'),
];
```

<!-- preview: core-overview -->

## Pre-built Actions

| Class | Description |
|-------|-------------|
| `DeleteAction` | Single record delete with confirmation |
| `DeleteBulkAction` | Bulk delete with confirmation |
| `RestoreAction` | Restore of one soft-deleted record, with confirmation |
| `ForceDeleteAction` | Permanent delete of one soft-deleted record, with confirmation |
| `RestoreBulkAction` | Bulk restore of soft-deleted records, with confirmation |
| `ForceDeleteBulkAction` | Bulk permanent delete of soft-deleted records, with confirmation |
| `EditAction` | Opens edit modal/form |
| `ViewAction` | Opens view modal |
| `PreviewAction` | The record as your frontend draws it, in a sandboxed frame in a slide-over — [Record Preview](preview.md) |

```php
use NyonCode\WireCore\Actions\DeleteAction;
use NyonCode\WireCore\Actions\DeleteBulkAction;

$table->actions([DeleteAction::make()->action(fn ($record) => $record->delete())])
      ->bulkActions([DeleteBulkAction::make()->action(fn ($records) => $records->each->delete())]);
```

Each preset ships the label, icon, color and confirmation modal; you supply the
behavior with `->action()`. A delete, force-delete or restore preset given no
callback refuses to run and says so in an error notification, rather than
confirming a change it never made. The soft-delete presets pair with a table scoped to
trashed records (e.g. `->query(User::onlyTrashed())`):

```php
use NyonCode\WireCore\Actions\ForceDeleteBulkAction;
use NyonCode\WireCore\Actions\RestoreBulkAction;

$table->bulkActions([
    RestoreBulkAction::make()->action(fn ($records) => $records->each->restore()),
    ForceDeleteBulkAction::make()->action(fn ($records) => $records->each->forceDelete()),
]);
```

## A Preset Of Your Own

When the same `Action::make()` chain turns up on a second surface, make it a
class — the way the presets above are built:

```bash
php artisan make:wire-action Archive
php artisan make:wire-action Archive --bulk
```

The first writes `app/Wire/Actions/ArchiveAction.php`, the second
`ArchiveBulkAction.php` extending `BulkAction`. Not `app/Actions`, which is
where an application keeps its business actions — a button that calls one is
not one. The name, label and default `make()` argument come from what you typed:

```php
namespace App\Wire\Actions;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Action;

class ArchiveAction extends Action
{
    public function __construct(string $name = 'archive')
    {
        parent::__construct($name);

        $this->label('Archive') // [tl! focus:start]
            ->icon('bolt')
            ->requiresConfirmation()
            ->action(function (Model $record): void {
                $record->update(['archived_at' => now()]);
            }); // [tl! focus:end]
    }

    public static function make(string $name = 'archive'): static
    {
        return new static($name);
    }
}
```

The constructor sets the defaults, so anything is still changeable per use —
`ArchiveAction::make()->label('Shelve')`. The callback asks for what it needs by
name: `$record`, `$data` (the modal form's values), `$action`; the bulk one
receives `$records`, the loaded selection. An action has no view of its own,
so there is none to generate. `php artisan vendor:publish --tag=wire-core::stubs`
lets you change what it writes.

## Basic Usage

```php
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\HeaderAction;

// Row action
Action::make('edit')
    ->label('Edit')
    ->icon('pencil')
    ->color('primary')
    ->url(fn (User $record) => route('users.edit', $record)) // [tl! focus]

// Row action with callback
Action::make('archive')
    ->label('Archive')
    ->icon('archive')
    ->action(fn (User $record) => $record->update(['archived' => true])) // [tl! focus]
    ->successNotification('Archived!')

// Bulk action
BulkAction::make('export')
    ->label('Export Selected')
    ->icon('download')
    ->action(fn (Collection $records) => Excel::download($records)) // [tl! focus:start]
    ->deselectRecordsAfterCompletion() // [tl! focus:end]

// Header action
HeaderAction::make('create')
    ->label('New User')
    ->icon('plus')
    ->url(route('users.create'))
    ->badge(fn () => User::whereNull('verified_at')->count()) // [tl! focus:start]
    ->badgeColor('danger') // [tl! focus:end]
```

## Action Groups

Collapse secondary actions into a dropdown menu. On a phone the menu opens as a
bottom sheet — override with `->sheetOnMobile(false)` / `->mobileBreakpoint('md')`;
see [mobile presentation](../../start/configuration.md#mobile).

```php
use NyonCode\WireCore\Actions\ActionGroup;

$table->actions([
    ActionGroup::make([
        Action::make('view')->icon('outline:eye'),
        Action::make('edit')->icon('pencil')->color('primary'),
        Action::make('duplicate')->icon('outline:document-duplicate'),
        DeleteAction::make()->action(fn ($record) => $record->delete()),
    ]),
]);
```

<!-- preview: table-actions-group -->

Dividers separate the items, by hand with `Action::divider()` or between every pair with `->divided()`:

```php
use NyonCode\WireCore\Actions\ActionGroup;

$table->actions([
    Action::make('edit')->icon('pencil'),

    ActionGroup::make([
        Action::make('duplicate')
            ->icon('copy')
            ->action(fn ($record) => $record->replicate()->save()),
        Action::make('archive')
            ->icon('archive')
            ->action(fn ($record) => $record->archive()),
        Action::divider(),                    // visual separator [tl! focus]
        Action::make('delete')
            ->icon('trash')
            ->color('danger')
            ->requiresConfirmation()
            ->action(fn ($record) => $record->delete()),
    ])->divided(),                            // auto-insert dividers between items [tl! focus]
]);
```

Groups support `badge()` and `badgeColor()` just like HeaderAction, plus three
settings of their own:

```php
->dropdownPosition(string|Placement $position)   // 'bottom-start'|'bottom-end'|'top-start'|'top-end' — default 'bottom-end'
->dropdownWidth(string $width)                   // a Tailwind width class for the panel, e.g. 'w-56'
->lazyMenu(bool $lazy = true)                    // build the menu in the browser on first open
```

`lazyMenu()` is the one worth a sentence. By default a group renders its whole
menu into every row; with it the row carries the trigger and a JSON spec of the
items, and the menu is built on first open. That trades a small open-time cost
for a large drop in per-row render work — worth it on a long table where every
row has a group, and not worth it on a table with three rows.

## Dynamic Properties

All properties support Closures — evaluated per-record at render time:

```php
Action::make('toggle')
    ->label(fn (User $record) => $record->is_active ? 'Deactivate' : 'Activate')
    ->color(fn (User $record) => $record->is_active ? 'danger' : 'success')
    ->icon(fn (User $record) => $record->is_active ? 'x' : 'check')
    ->hidden(fn (User $record) => $record->trashed())
```

## BaseAction API Reference

Shared across Action, BulkAction, HeaderAction:

```php
->label(string|Closure $label)
->icon(string|Closure $icon, ?string $position = null)   // position: 'before' | 'after'
->color(string|Closure $color)          // primary, danger, success, warning, info, gray
->size(string $size)                    // xs, sm, md, lg
->outlined(bool $outlined = true)
->tooltip(string|Closure $tooltip)
->action(Closure $callback)
->hidden(bool|Closure $hidden = true)
->visible(bool|Closure $visible = true)
->recordAbility(?string $ability)   // 'create'|'update'|'delete'|'view'|… — asked of the table it sits on
->disabled(bool|Closure $disabled = true)
->requiresConfirmation()
->modalHeading(string $heading)
->modalDescription(string $description)
->modalIcon(string $icon, ?string $color)
->modalWidth(string $width)
->modalSubmitActionLabel(string $label)
->modalCancelActionLabel(string $label)
->slideOver()
->form(array $components)
->infolist(array|Infolist|Closure $components)
->modalContent(Htmlable|Closure|null $content)   // read-only body of your own
->fillFormUsing(Closure $fn)
->steps(array $steps)
->modal(ModalContract $modal)        // Modal | SlideOver | ConfirmationDialog | Wizard
->before(Closure $fn)
->after(Closure $fn)
->successNotification(string $message)
->failureNotification(string $message)
->transaction(bool $condition = true, ?string $connection = null)   // before + callback + after in one DB transaction — default off
->keyboardShortcut(string $keys)
->extraAttributes(array|Closure $attrs)   // `class` joins the button's own classes
```

Row-action (`Action`) presentation overrides, honored under `Table::actionsStyle('quiet')`:

```php
->quiet(bool $quiet = true)   // neutral at rest, color on hover/focus (usually set table-wide)
->solid(bool $solid = true)   // force the solid fill even under a quiet table
```

## Blade Components

```blade
<x-wire-actions::button :action="$action" />
<x-wire-actions::group :group="$group" />
<x-wire-actions::modal-host :component="$this" />  {{-- for a WithActions host --}}
<x-wire-actions::halt-host :component="$this" />   {{-- only for a halt without the runtime --}}
```

## In This Section

| Page | What it covers |
| --- | --- |
| [Action Modals](modals.md) | Confirmation, slide-over, form, infolist and content modals, wizards, and stacking them |
| [Lifecycle And Queues](lifecycle.md) | The hooks around a run, halting it from inside one — or from a component with no actions at all — and handing the work to a queue |
| [Buttons And Appearance](appearance.md) | Icon buttons, links, shortcuts, sizing, and the quiet row variant |
| [Outside A Table](standalone.md) | `WithActions` on any Livewire component |
| [Record Preview](preview.md) | `PreviewAction` and `<x-wire::record-preview>`: a record in a frame, a width switcher, a reload after save |
| [Workflow And Transitions](workflow.md) | Which state moves are legal, declared in one place |

## Related

- [Modals](../modals.md) — the modal classes an action opens
- [Table Actions](../../table/actions.md) — the table's own row, bulk and header actions
- [Record Actions](../../table/record-actions.md) — a whole row as an affordance
- [Notifications](../notifications/index.md) — what an action says when it finishes
- [Authorization](../../start/authorization.md) — the gate every action consults
