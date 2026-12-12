<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Core\Hydration\Dehydrator;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\Toggle;
use NyonCode\WireForms\Forms\Runtime\StateDehydrator;
use NyonCode\WireTable\Table;

/**
 * Set one or more fields to the same value on every selected record — "move
 * these 40 invoices to Paid", "assign these tickets to Eva".
 *
 * Each field you list is drawn behind a switch, "Change Status", and only the
 * switched-on fields are written: a bulk edit that also wrote every field it
 * showed would blank whatever the user left alone. The rest of the record is
 * untouched.
 *
 * Records are saved one by one through Eloquent, so casts, observers, the audit
 * trail and optimistic locking all see an ordinary save. A record the user may
 * not update — the table's `authorize()` / `authorizeUpdate()` rule when the
 * table asks one, else a policy with an `update` method that says no — is
 * skipped and counted, never written; the notification says how many were changed and how
 * many were not. Before it runs, the host has already left out what the table
 * refuses itself — a record `rowInactive()` locks for editing, and one the
 * table's `update` rule refuses — since its record ability is `update`.
 *
 * The selection arrives as the table's capped collection
 * ({@see Table::bulkMaxRecords()}).
 *
 * @phpstan-consistent-constructor
 */
class BulkEditAction extends BulkAction
{
    /** @var list<Field> */
    protected array $editableFields = [];

    /** @var list<Field> The switches and fields the modal draws, in order. */
    protected array $formSchema = [];

    /** @var list<Field> The modal's copy of each editable field, in the same order. */
    protected array $drawnFields = [];

    public function __construct(string $name = 'bulkEdit')
    {
        parent::__construct($name);
        $this->recordAbility('update');

        $this->label(Trans::get('wire-table::messages.bulk_edit_label'))
            ->icon('pencil-square')
            ->modalHeading(Trans::get('wire-table::messages.bulk_edit_heading'))
            ->modalSubmitActionLabel(Trans::get('wire-table::messages.bulk_edit_submit'))
            ->action(fn (Collection $records, array $data): array => $this->applyTo($records, $data));
    }

    public static function make(string $name = 'bulkEdit'): static
    {
        return new static($name);
    }

    /**
     * The fields the user may set, each behind its own "Change …" switch.
     *
     * @param  array<int, Field>  $fields
     */
    public function fields(array $fields): static
    {
        $this->editableFields = array_values($fields);
        $schema = [];
        $this->drawnFields = [];

        foreach ($this->editableFields as $field) {
            $switch = self::switchFor($field->getName());

            $schema[] = Toggle::make($switch)
                ->label(Trans::get('wire-table::messages.bulk_edit_change', ['field' => (string) $field->getLabel()]))
                ->live();
            // A copy is drawn, shown once its switch is on *and* when its own
            // visibility says so. Bound to the modal's state, it also decides
            // what is written ({@see changesFrom()}).
            $schema[] = $this->drawnFields[] = (clone $field)->andVisible(static fn ($get): bool => (bool) $get($switch));
        }

        $this->formSchema = $schema;

        return $this->form($schema);
    }

    /** @return list<Field> */
    public function getEditableFields(): array
    {
        return $this->editableFields;
    }

    /** @return list<Field> */
    public function getFormSchema(): array
    {
        return $this->formSchema;
    }

    /**
     * The attributes the form asked to change: the switched-on fields the form
     * would write — not hidden, disabled, read-only or `dehydrated(false)`,
     * the rule a form save applies ({@see StateDehydrator::writesBrowserValue()})
     * — and nothing that was not listed.
     *
     * Asked of the modal's own copy of the field once the modal has bound it,
     * so a `visible(fn ($get) …)` reads the values the user is looking at; the
     * field as declared answers only a call made without a modal.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function changesFrom(array $data): array
    {
        $changes = [];

        $dehydrator = new StateDehydrator;

        foreach ($this->editableFields as $index => $field) {
            $name = $field->getName();
            $drawn = $this->drawnFields[$index];
            $decides = $drawn->getLivewire() !== null ? $drawn : $field;

            // A field the form would not write is not written through a bulk
            // edit either, whatever the request switched on.
            if (! $dehydrator->writesBrowserValue($decides)) {
                continue;
            }

            if (($data[self::switchFor($name)] ?? false) && array_key_exists($name, $data)) {
                $changes[$name] = $data[$name];
            }
        }

        return $changes;
    }

    /**
     * Check the changes against each field's own rules — its `rules()`, its
     * `required()`, and the option set a select implies — here, not only in the
     * modal: the endpoint that runs this takes its data from the request, and a
     * value the form would refuse must not reach a record by another way.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ValidationException
     */
    protected function validateChanges(array $changes): void
    {
        $rules = [];

        foreach ($this->editableFields as $field) {
            $name = $field->getName();

            if (! array_key_exists($name, $changes)) {
                continue;
            }

            $rules[$name] = $field->getValidationRules();

            // A field with a fixed option set accepts only those keys. A select
            // does not say so in its own rules, and a bulk write is the last
            // place to find out a crafted value was not one of them.
            if (method_exists($field, 'getOptions') && is_array($options = $field->getOptions()) && $options !== []) {
                $multiple = method_exists($field, 'isMultiple') && $field->isMultiple();
                $allowed = Rule::in(array_map('strval', array_keys($options)));

                if ($multiple) {
                    $rules[$name][] = 'array';
                    $rules[$name.'.*'] = [$allowed];
                } else {
                    $rules[$name][] = $allowed;
                }
            }
        }

        Validator::make($changes, $rules)->validate();
    }

    /**
     * Write the changes to each record the user may update.
     *
     * @param  Collection<int, mixed>  $records
     * @param  array<string, mixed>  $data
     * @return array{updated: int, skipped: int}
     */
    public function applyTo(Collection $records, array $data): array
    {
        $changes = $this->changesFrom($data);
        $updated = 0;
        $skipped = 0;

        if ($changes === []) {
            return ['updated' => 0, 'skipped' => 0];
        }

        $this->validateChanges($changes);

        $dehydrator = app(Dehydrator::class);

        foreach ($records as $record) {
            // The model has the last word too: a record that guards a listed
            // attribute is skipped and counted, never half-written in silence.
            if (! $record instanceof Model || ! $this->mayUpdate($record) || ! self::accepts($record, $changes)) {
                $skipped++;

                continue;
            }

            // Through the form's own Dehydrator, so a value is cast back the way
            // a form save casts it.
            $dehydrator->dehydrate($changes, $record);
            $record->save();
            $updated++;
        }

        $message = trans_choice('wire-table::messages.bulk_edit_done', $updated, ['count' => $updated]);

        if ($skipped > 0) {
            $message .= ' '.trans_choice('wire-table::messages.bulk_edit_skipped', $skipped, ['count' => $skipped]);
        }

        $this->successNotification($message);

        return ['updated' => $updated, 'skipped' => $skipped];
    }

    /**
     * The table's `update` answer when the table asks one — its override has
     * the last word over the policy, as everywhere else the table writes a
     * record. Otherwise the policy's, asked only where a policy answers
     * `update`: no policy, no opinion.
     */
    private function mayUpdate(Model $record): bool
    {
        if ($this->recordAuthority?->authorizesRecordAbility('update')) {
            return $this->recordAuthority->allowsRecordAbility('update', $record);
        }

        $policy = Gate::getPolicyFor($record);

        if ($policy === null || ! method_exists($policy, 'update')) {
            return true;
        }

        return Gate::allows('update', $record);
    }

    /**
     * Whether the model lets every changed attribute be mass-assigned.
     *
     * @param  array<string, mixed>  $changes
     */
    private static function accepts(Model $record, array $changes): bool
    {
        foreach (array_keys($changes) as $attribute) {
            if (! $record->isFillable($attribute)) {
                return false;
            }
        }

        return true;
    }

    /** The switch that says a field is to be written. */
    private static function switchFor(string $field): string
    {
        return '__change_'.str_replace('.', '__', $field);
    }
}
