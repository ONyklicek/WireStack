---
order: 21
api_class: NyonCode\WireCore\Foundation\Schema\EmptyState
summary: "What a surface shows when there is nothing to show: an icon, a heading, a sentence, and the actions that fix it."
---

# Empty State

The screen a user meets before they have created anything. `EmptyState` is a
centred icon, a heading, a sentence and — the part that matters — the buttons
that get them out of it. Reach for it wherever a list can legitimately be empty,
and say what to do next rather than only that there is nothing here.

```php
use NyonCode\WireCore\Foundation\Schema\EmptyState;
```

## How It Works

An empty state is a **layout component**: no value, no state path. It renders one
centred column — a soft grey circle holding the icon, then a heading, then a
description, then a row of actions.

**Every part is optional and independently omitted.** No icon, no circle. Neither
a heading nor a description, and the whole text block disappears. No actions, no
button row. An `EmptyState::make()` with nothing set renders an empty centred
`div`, which is why the useful minimum is a heading plus one action.

**The description only gets its top margin when a heading is above it**, so a
description on its own sits where the heading would have been rather than
floating below a gap.

**An action goes in as itself, and is clicked through its host.** Each entry is
an `Htmlable` or a string. An `Action` is `Htmlable`, so it renders as the very
button its `render()` draws — one whose click is `wire:click="mountAction('invite')"`.
That button carries the action's **name** and nothing else: the label, the
closure and the authorization are found again, by that name, on the Livewire
component the empty state renders in. So the action must also be declared where
that component looks for it — in `actions()` on a component using `WithActions`,
or among a panel page's header actions. An action that exists only inside
`->actions([...])` draws a button that does nothing when clicked.

A string is echoed as it is, for markup of your own:

```php
->actions(['<a href="/orders/import">Import orders</a>'])
```

The table's "no records" state and the standalone `<x-wire::empty-state>` tag
render through the same partial, so whatever you learn here holds in all three.

## Basic Usage

```php
EmptyState::make()
    ->icon('outline:inbox')
    ->heading('No orders yet')
    ->description('Orders will appear here as soon as your first customer checks out.')
```

## With Something To Do About It

```php
use NyonCode\WireCore\Actions\Action;

EmptyState::make()
    ->icon('outline:users')
    ->heading('No team members')
    ->description('Invite someone to collaborate on this project.')
    ->actions([
        Action::make('invite')->label('Invite a teammate'),   // [tl! focus]
    ])
```

<!-- preview: core-empty-state -->

The action is passed as it is — no `->toHtml()` needed, though calling it draws
the same button. Buttons wrap onto more rows if you pass several, and the row is
centred under the description. For the click to run anything, the host has to
know the action by name; the next example shows the whole of it.

## A Closure Instead Of A String

`heading()` and `description()` both accept a closure, resolved on read, so the
message can depend on what the user is looking at:

```php
EmptyState::make()
    ->icon('outline:magnifying-glass')
    ->heading(fn (): string => "Nothing matches \"{$this->search}\"")   // [tl! focus]
    ->description('Try a shorter search, or clear the filters.')
```

## Extended Example

A dashboard panel that shows either its content or an empty state, inside a real
Livewire host. The invite action is declared once and used twice: `actions()`
is where a click finds it, the empty state is where it is drawn.

```php
use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Foundation\Schema\EmptyState;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireForms\Concerns\WithActions;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

class ProjectOverview extends Component
{
    use WithActions;
    use WithForms;

    public ?array $data = [];

    /** @return array<int, Action> */
    protected function actions(): array
    {
        return [$this->inviteAction()];                             // [tl! focus]
    }

    public function inviteAction(): Action
    {
        return Action::make('invite')
            ->label('Invite a teammate')
            ->action(fn () => $this->invite());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('members')
                    ->label('Team')
                    ->schema([
                        EmptyState::make()                                  // [tl! focus:start]
                            ->icon('outline:users')
                            ->heading('No team members yet')
                            ->description('Invite someone to collaborate on this project.')
                            ->actions([$this->inviteAction()])
                            ->visible(fn (): bool => $this->members->isEmpty()),
                    ]),                                                      // [tl! focus:end]
            ]);
    }

    public function invite(): void
    {
        // ...
    }
}
```

The same holds anywhere an action is echoed rather than given its own tag —
`{{ $this->inviteAction() }}` in this component's view draws the same button,
and the click lands in the same `actions()`.

`visible()` comes from the shared layout surface, so the empty state is absent
from the markup entirely once there is something to show.

## Standalone Tag

The same partial as a Blade tag, for a surface that has no schema:

```blade
<x-wire::empty-state icon="outline:inbox" heading="No records yet" />
```

A table's own empty state is configured on the table rather than built here —
see [Tables](../../table/overview.md).

## EmptyState API

```php
->icon(string|Icon|null $icon)                     // shown in a soft circle above the heading
->heading(string|Closure|null $heading)            // the primary line
->description(string|Closure|null $description)    // the secondary line under it
->actions(array $actions)                          // Htmlable (an Action) or HTML strings — see How It Works
->getIcon(): ?string
->getHeading(): ?string
->getDescription(): ?string
->getActionsHtml(): array
```

Everything else — `visible()`, `hidden()`, `columnSpan()`, `schema()` — is the
shared layout surface. See [Common Layout API](overview.md#common-layout-api).

## Related

- [Schema](overview.md) — the vocabulary this belongs to, and the shared surface
- [Callout](callout.md) — the other prime component
- [Actions](../actions/index.md) — what goes in the button row
- [Tables](../../table/overview.md) — the table's own "no records" state
