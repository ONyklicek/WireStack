---
order: 32
summary: A form that saves itself a moment after typing stops, through the host's own save, without overwriting a newer version.
---

# Autosave

A long form — an article, a contract, a block editor — loses work when the person
forgets to press Save. Autosave sends the form's state on its own, a moment after
typing stops, through the same save the page's button runs. It never writes a form
that did not change, it never throws an exception into the page, and with the
form's optimistic lock it never overwrites a version somebody else saved in the
meantime.

## How It Works

Autosave has two halves, and they split *when* from *what*.

**When is the browser's.** The `wireAutosave` controller keeps a baseline: the
form's state as a string, taken when the page loads and moved by every successful
save. "Changed" means the current state differs from that baseline — the same
comparison the [unsaved-changes warning](../panels/pages.md) uses — so typing a
value and deleting it again sends nothing, and a field that writes state without
a DOM event (a picker, a rich editor) is seen like any other. A change starts a
quiet period (`delay`); every further change restarts it; when it ends, the state
is sent once. Only one autosave is in flight at a time, and a change typed while
one is in flight is sent after it.

**What is the host's.** The controller calls the host's `autosave()` action, which
the `InteractsWithAutosave` trait provides. It runs the host's
`performAutosave()` — abstract, because only the host knows whether this person
may save, which form to save, and that an autosave should not redirect.
Validation and the transaction are the save's own; autosave adds nothing to them.
The one thing it changes is the "saved" notification: the host's forms send none
during an autosave, because the indicator already says it — the button's save
still notifies.

**The answer is a status, not an exception.** `autosave()` returns
`['status' => …]`, and the controller shows it:

| Status | Meaning | What happens next |
|--------|---------|-------------------|
| `pending` | Changed, waiting for the quiet period | Sent when typing stops |
| `saving` | In flight | — |
| `saved` | Written; the baseline moved | The next change starts over |
| `invalid` | Validation failed; the errors are on the form | The next change tries again |
| `conflict` | The record has a newer version | Nothing more is sent until the page reloads |
| `error` | The request failed (network, server error) | The next change tries again |

**The lock is the form's.** Give the form [`optimisticLock()`](save-lifecycle.md#optimistic-locking)
and the version check runs inside the save's transaction under `lockForUpdate()`.
Every save of this page — the autosave and the host's own button — moves the lock's
baseline, so the page never mistakes its own write for somebody else's. A save
that meets a newer version throws `StaleModelException`; `autosave()` answers it
as `conflict`, puts the form's conflict error on the form and calls the host's
`autosaveConflicted()` hook. Without the lock an autosave writes last-wins, exactly
as the button would.

A successful save, autosaved or not, also tells an enclosing `wireUnsavedChanges`
that the form is saved (`wire-autosave:saved`), so leaving the page right after an
autosave warns about nothing, and a kept draft is discarded.

## Basic Usage

Use the trait on the Livewire component that hosts the form, implement
`performAutosave()`, and place the indicator next to the form:

```php
use Livewire\Component;
use NyonCode\WireForms\Concerns\InteractsWithAutosave;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

class EditArticle extends Component
{
    use InteractsWithAutosave; // [tl! focus]
    use WithForms;

    public Article $record;

    public array $data = [];

    public function mount(Article $record): void
    {
        $this->record = $record;
        $this->form->model($record)->fill($record->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->record)
            ->optimisticLock() // [tl! focus]
            ->schema([/* … */]);
    }

    public function save(): void
    {
        $this->authorize('update', $this->record);
        $this->form->save();
    }

    protected function performAutosave(): void // [tl! focus:start]
    {
        $this->authorize('update', $this->record);
        $this->form->save();
    } // [tl! focus:end]
}
```

```blade
<div>
    @include('wire-forms::partials.autosave', ['config' => $this->autosaveConfig(delay: 2000)])

    {{ $this->form }}

    <button wire:click="save">Save</button>
</div>
```

The partial renders the controller and its indicator in one element and delivers
the forms bundle it needs, so it also works inside a modal or after
`wire:navigate`.

## Handling A Conflict

A conflict writes nothing, and autosave stops for the rest of the page's life. What
to offer — reload, compare, copy the text out — is the page's decision. Set state
for it in the hook; the form already carries the conflict error
(`wire-forms::messages.stale`) on its state path:

```php
use NyonCode\WireForms\Forms\Runtime\StaleModelException;

public bool $staleBanner = false;

protected function autosaveConflicted(StaleModelException $e): void // [tl! focus:start]
{
    $this->staleBanner = true;
} // [tl! focus:end]
```

The browser hears it too: the controller dispatches `wire-autosave:conflict`
(and `wire-autosave:invalid`, `wire-autosave:error`, `wire-autosave:saved`) from
its element, with `{ path }` in `detail`.

## Testing And Styling Hooks

- `data-testid="form-autosave"` — the controller element; its `data-status` is the
  current status (`idle`, `pending`, `saving`, `saved`, `invalid`, `conflict`,
  `error`).
- `data-testid="form-autosave-status"` — the visible text.

In a Pest test, call the action and assert the answer:

```php
Livewire::test(EditArticle::class, ['record' => $article])
    ->set('data.title', 'New title')
    ->call('autosave')
    ->assertReturned(['status' => 'saved']); // [tl! focus]
```

## Methods

| Method | Type | Description |
|--------|------|-------------|
| `performAutosave(): void` | abstract, `protected` | Write the form — authorise, then `$this->form->save()` |
| `autosave(): array` | action | Runs `performAutosave()` and answers `['status' => 'saved' \| 'invalid' \| 'conflict']` |
| `autosaveConflicted(StaleModelException $e): void` | `protected` hook | Called on a conflict; nothing was written |
| `autosaveConfig(int $delay = 2000, string $path = 'data', string $saveMethod = 'save'): array` | config | What the partial hands the controller; `delay` is at least 250 ms |
| `AutosaveStatus` | enum | `Saved`, `Invalid`, `Conflict` — the server's answers |
