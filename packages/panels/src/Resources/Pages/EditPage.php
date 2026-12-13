<?php

declare(strict_types=1);

namespace NyonCode\WirePanels\Resources\Pages;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use NyonCode\WireCore\Core\Plugin\Contracts\IdentifiesHookTarget;
use NyonCode\WireCore\Core\Resources\Contracts\DescribesResource;
use NyonCode\WireCore\Core\Resources\Contracts\ProvidesBreadcrumbs;
use NyonCode\WireForms\Contracts\ProvidesResourceForm;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;
use NyonCode\WirePanels\Pages\Concerns\HostsPageActions;
use NyonCode\WirePanels\Pages\Concerns\InteractsWithPageWidgets;
use NyonCode\WirePanels\Pages\Contracts\HasHeaderActions;
use NyonCode\WirePanels\Resources\Concerns\BelongsToResource;
use NyonCode\WirePanels\Resources\Concerns\CanDeleteRecord;
use NyonCode\WirePanels\Resources\Concerns\EmbedsRelationManagers;
use NyonCode\WirePanels\Resources\Concerns\InteractsWithModelPolicy;
use NyonCode\WirePanels\Resources\Concerns\InteractsWithRecordPreview;
use NyonCode\WirePanels\Resources\Concerns\InteractsWithUnsavedChanges;
use NyonCode\WirePanels\Resources\Concerns\LinksToRecordPages;
use NyonCode\WirePanels\Resources\Concerns\RedirectsAfterSave;
use NyonCode\WirePanels\Resources\Concerns\ResolvesOneRecord;

/**
 * A full page editing one of a resource's records.
 *
 * The same form the create page uses — one schema, not two, because a create
 * form and an edit form that drift apart is the failure this shape prevents.
 * What differs is only that this one starts bound to a record:
 *
 *   class EditOrder extends EditPage
 *   {
 *       protected static ?string $resource = OrderResource::class;
 *   }
 *
 *   `@livewire`(EditOrder::class, ['record' => $order->getKey()])
 *
 * The record arrives as a **key**, not a model. A Livewire component's mount
 * arguments end up in its snapshot, and a hydrated model there is both larger
 * than the key and stale by the time the next request lands — so the key is what
 * travels and the record is resolved per request.
 */
abstract class EditPage extends Component implements HasHeaderActions, IdentifiesHookTarget, ProvidesBreadcrumbs
{
    use BelongsToResource;
    use CanDeleteRecord;
    use EmbedsRelationManagers;
    use HostsPageActions;
    use InteractsWithModelPolicy;
    use InteractsWithPageWidgets;
    use InteractsWithRecordPreview;
    use InteractsWithUnsavedChanges;
    use LinksToRecordPages;
    use RedirectsAfterSave;
    use ResolvesOneRecord;
    use WithForms;

    /**
     * The resource whose record this edits, or null when the page builds its own
     * form and resolves its own record.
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

    public function form(Form $form): Form
    {
        $resource = $this->requireResource(ProvidesResourceForm::class);

        // Eloquent, or a refusal that names the way out: the save lifecycle is
        // Eloquent all the way down, so a record that cannot be a model is
        // caught here rather than inside the save.
        $model = $this->requireEloquentRecord();

        $form = $form->statePath('data');

        return $resource->form($model !== null ? $form->model($model) : $form);
    }

    /** Opening the edit page of a record is updating it: the policy's `update`. */
    protected function authorizeRecordAccess(): void
    {
        $this->authorizeSave();
    }

    /**
     * Asked again on save, not only on the way in: a page stays open while what
     * the user may do changes under it.
     */
    protected function authorizeSave(): void
    {
        $record = $this->headerActionRecord();

        if ($record !== null) {
            $this->authorizeModelAbility('update', $record);
        }
    }

    /** An edit page is titled by the singular, like the create page. */
    public function getTitle(): ?string
    {
        if ($this->title !== null) {
            return $this->title;
        }

        $label = $this->resourceLabel();

        return $label !== null ? __('wire-panels::messages.edit', ['label' => $label]) : null;
    }

    /**
     * Nowhere, by default — an edit stays on the record it edited.
     *
     * There is nothing to escape from: the record exists, the page is already
     * its own, and the form now holds exactly what was written. Saving twice
     * writes the same row twice rather than filing a duplicate, which is the
     * difference from the create page.
     *
     * An application that wants the list back overrides this and says so:
     *
     *   protected function getRedirectUrl(mixed $record): ?string
     *   {
     *       return $this->pageUrl('index');
     *   }
     */
    protected function getRedirectUrl(mixed $record): ?string
    {
        return null;
    }

    /** Seed the form once the record is known — {@see ResolvesOneRecord::mount()}. */
    protected function mountedRecord(): void
    {
        // Blanks first, then the record over them: a field the record has no
        // column for still needs its key in the bag, or its control entangles
        // a path that is not there and silently never writes.
        $this->data = $this->form->getInitialState();

        $this->form->fill($this->recordData());
    }

    /**
     * What the form is seeded with.
     *
     * @return array<string, mixed>
     */
    protected function recordData(): array
    {
        return $this->recordAttributes();
    }

    public function render(): View
    {
        // Resolved once and passed on — see the note on the view page's render.
        $record = $this->nativeRecord();

        return view('wire-panels::pages.edit-page', [
            'title' => $this->getTitle(),
            'breadcrumbs' => $this->breadcrumbs(),
            'headerActions' => $this->renderedHeaderActions(),
            'headerWidgets' => $this->pageWidgetsForView('header'),
            'footerWidgets' => $this->pageWidgetsForView('footer'),
            'unsavedChanges' => $this->unsavedChangesConfig(),
            'subNavigation' => $this->subNavigation($record),
            'relationManagers' => $this->relationManagers(),
            // Not `record`: that is the public property holding the *key*, and
            // Livewire injects public properties into the view scope, where it
            // would shadow this.
            'ownerRecord' => $record,
            'recordPreview' => $this->recordPreview($record),
        ]);
    }
}
