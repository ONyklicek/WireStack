<?php

declare(strict_types=1);

namespace NyonCode\WirePanels\Resources\Pages;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Livewire\Component;
use NyonCode\WireCore\Core\Plugin\Contracts\IdentifiesHookTarget;
use NyonCode\WireCore\Core\Resources\Contracts\DescribesResource;
use NyonCode\WireCore\Core\Resources\Contracts\ProvidesBreadcrumbs;
use NyonCode\WireForms\Contracts\ProvidesResourceForm;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;
use NyonCode\WirePanels\Exceptions\ResourcePageException;
use NyonCode\WirePanels\Pages\Concerns\HostsPageActions;
use NyonCode\WirePanels\Pages\Concerns\InteractsWithPageWidgets;
use NyonCode\WirePanels\Pages\Contracts\HasHeaderActions;
use NyonCode\WirePanels\Resources\Concerns\BelongsToResource;
use NyonCode\WirePanels\Resources\Concerns\InteractsWithModelPolicy;
use NyonCode\WirePanels\Resources\Concerns\InteractsWithUnsavedChanges;
use NyonCode\WirePanels\Resources\Concerns\RedirectsAfterSave;

/**
 * A full page creating one of a resource's records.
 *
 * `WithForms` finds a host's form by looking for a `form(Form $form): Form`
 * method — the same signature {@see ProvidesResourceForm} declares — so the page
 * is an ordinary form host and validation, wizards, file uploads, repeaters and
 * field actions all arrive unchanged.
 *
 *   class CreateOrder extends CreatePage
 *   {
 *       protected static ?string $resource = OrderResource::class;
 *   }
 *
 * Or write `form()` here and use no resource, exactly as any `WithForms`
 * component does. Both are first class (ADR 0020).
 *
 * **Persistence is the form's, not the page's.** `Form` already owns the save
 * lifecycle — validate, mutate, hooks, persist, notify — and binding the model
 * is all this adds. A resource over a non-Eloquent source declares
 * `Form::using()` in its own `form()` and this page is unchanged, which is the
 * whole of ADR 0020's answer to non-Eloquent writes.
 */
abstract class CreatePage extends Component implements HasHeaderActions, IdentifiesHookTarget, ProvidesBreadcrumbs
{
    use BelongsToResource;
    use HostsPageActions;
    use InteractsWithModelPolicy;
    use InteractsWithPageWidgets;
    use InteractsWithUnsavedChanges;
    use RedirectsAfterSave;
    use WithForms;

    /**
     * The resource whose record this creates, or null when the page builds its
     * own form.
     *
     * @var class-string<DescribesResource>|null
     */
    protected static ?string $resource = null;

    /**
     * The bound form state.
     *
     * Declared here, and the matching `statePath('data')` applied below, because
     * binding a form to its host is the page's job — the same division that lets
     * a resource's `table()` know nothing about the component rendering it. A
     * resource that needs a different path sets one in its own `form()`, which
     * runs after this and therefore wins.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * Seed the state bag before anything binds to it.
     *
     * Not cosmetic: a select or a date picker entangles its own path, and
     * entangling a key the bag does not have is a silent no-op — the control
     * renders and never writes. `Form::getInitialState()` exists for exactly
     * this, which is how the action modals seed theirs.
     *
     * The edit page seeds from the record instead, layering over the same
     * blanks.
     */
    public function mount(): void
    {
        $this->authorizeSave();

        $this->data = $this->form->getInitialState();
    }

    public function form(Form $form): Form
    {
        $resource = $this->requireResource(ProvidesResourceForm::class);

        // The model is bound here rather than left to the resource's form():
        // the resource already declares which entity it owns, and asking it to
        // repeat that inside every form() is the kind of duplication that only
        // shows up when the two disagree.
        $model = static::$resource::modelClass();

        $form = $form->statePath('data');

        return $resource->form($model !== null ? $form->model($this->newRecord($model)) : $form);
    }

    /**
     * What the form creates: the model's class, or — for a nested resource — a
     * child the parent's relationship has already made, carrying the parent's key.
     *
     * The form's save fills and saves whatever it is bound to, so a made child
     * is filed under its parent with nothing else to do.
     *
     * @param  class-string<Model>  $model
     * @return class-string<Model>|Model
     */
    protected function newRecord(string $model): string|Model
    {
        $relation = $this->parentRelation();

        if ($relation === null) {
            return $model;
        }

        if (! $relation instanceof HasOneOrMany) {
            throw ResourcePageException::cannotCreateThrough((string) static::$resource, static::$resource::parentRelationship(), $relation::class);
        }

        return $relation->make();
    }

    /** The policy's `create`, asked on the way in and again when the form saves. */
    protected function authorizeSave(): void
    {
        $this->authorizeModelAbility('create');
    }

    /** A create page is titled by the singular: "New order", not "Orders". */
    public function getTitle(): ?string
    {
        if ($this->title !== null) {
            return $this->title;
        }

        $label = $this->resourceLabel();

        return $label !== null ? __('wire-panels::messages.create', ['label' => $label]) : null;
    }

    /**
     * Where a successful create lands: the new record, or the list.
     *
     * The record's own page first, because the thing the user was making now
     * exists and looking at it is the obvious next step — view if the resource
     * has one, edit if it does not. The list is the fallback, and it is also
     * what an unroutable record falls back to: a resource over a non-Eloquent
     * source has no key to build a record URL from, and `pageUrl()` answers null
     * for the missing parameter rather than throwing.
     *
     * Staying is deliberately not an option here. The form is still full, the
     * record is already filed, and the second press of the same button files a
     * second one — which is the whole reason this page redirects and the edit
     * page does not.
     */
    protected function getRedirectUrl(mixed $record): ?string
    {
        return $this->reachablePageUrl('view', $record)
            ?? $this->reachablePageUrl('edit', $record)
            ?? $this->reachablePageUrl('index');
    }

    /** A create page is about no record, so neither are its actions. */
    protected function headerActionRecord(): ?Model
    {
        return null;
    }

    public function render(): View
    {
        return view('wire-panels::pages.create-page', [
            'title' => $this->getTitle(),
            'breadcrumbs' => $this->breadcrumbs(),
            'headerActions' => $this->renderedHeaderActions(),
            'headerWidgets' => $this->pageWidgetsForView('header'),
            'footerWidgets' => $this->pageWidgetsForView('footer'),
            'unsavedChanges' => $this->unsavedChangesConfig(),
        ]);
    }
}
