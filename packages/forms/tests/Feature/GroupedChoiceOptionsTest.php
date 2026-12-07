<?php

declare(strict_types=1);

use Illuminate\Support\Js;
use Illuminate\Support\ViewErrorBag;
use NyonCode\WireForms\Components\CheckboxList;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Support\OptionGroups;

/*
 * Groups are declared once, the same way on every choice field: an entry of
 * options() whose value is a map is a heading over the options under it. What
 * the field offers — validation, labels, the bulk toggles, the chips — reads the
 * flat map; only the views draw the headings. And a description or a heading is
 * something the search finds an option by.
 */

function gcoRender(Select|CheckboxList $field): string
{
    view()->share('errors', new ViewErrorBag);
    view()->share('_instance', new class
    {
        public function getId(): string
        {
            return 'test-component';
        }
    });

    $view = $field instanceof Select ? 'wire-forms::components.select' : 'wire-forms::components.checkbox-list';

    return view($view, ['field' => $field])->render();
}

/** A value as `@js` writes it into the markup. */
function gcoJs(mixed $value): string
{
    return (string) Js::from($value);
}

/** @return array<string, array<string, string>|string> */
function gcoPermissions(): array
{
    return [
        'Invoices' => ['invoices.view' => 'View invoices', 'invoices.create' => 'Create invoices'],
        'Users' => ['users.view' => 'View users'],
    ];
}

it('reads a grouped list as sections, a run of ungrouped options included', function () {
    $options = ['all' => 'Everything', ...gcoPermissions(), 'impersonate' => 'Impersonate'];

    expect(OptionGroups::flatten($options))->toBe([
        'all' => 'Everything',
        'invoices.view' => 'View invoices',
        'invoices.create' => 'Create invoices',
        'users.view' => 'View users',
        'impersonate' => 'Impersonate',
    ])
        ->and(OptionGroups::sections($options))->toBe([
            ['label' => null, 'options' => ['all' => 'Everything']],
            ['label' => 'Invoices', 'options' => ['invoices.view' => 'View invoices', 'invoices.create' => 'Create invoices']],
            ['label' => 'Users', 'options' => ['users.view' => 'View users']],
            ['label' => null, 'options' => ['impersonate' => 'Impersonate']],
        ])
        ->and(OptionGroups::headings($options))->toBe([
            'invoices.view' => 'Invoices',
            'invoices.create' => 'Invoices',
            'users.view' => 'Users',
        ]);
});

it('offers and refuses grouped options exactly like flat ones', function (Select|CheckboxList $field) {
    expect($field->getOptions())->toHaveKeys(['invoices.view', 'invoices.create', 'users.view'])
        ->and($field->offersOption('users.view'))->toBeTrue()
        ->and($field->offersOption('Invoices'))->toBeFalse()
        ->and($field->offersOption('billing.view'))->toBeFalse();
})->with([
    'select' => fn () => Select::make('grants')->multiple()->options(gcoPermissions()),
    'checkbox list' => fn () => CheckboxList::make('grants')->options(gcoPermissions()),
    'closure' => fn () => Select::make('grants')->multiple()->options(fn (): array => gcoPermissions()),
]);

it('hands the combobox each grouped option with its heading and description', function () {
    $html = gcoRender(
        Select::make('grants')->multiple()->searchable()
            ->options(gcoPermissions())
            ->descriptions(['invoices.create' => 'Drafts and sends.'])
    );

    expect($html)
        ->toContain('initialOptions: '.gcoJs([
            ['invoices.view', 'View invoices', null, 'Invoices'],
            ['invoices.create', 'Create invoices', 'Drafts and sends.', 'Invoices'],
            ['users.view', 'View users', null, 'Users'],
        ]))
        ->toContain('row in ($data.filteredRows ?? [])');
});

it('ships a plain list as plain pairs', function () {
    // The third and fourth element are there only where there is something to
    // say: a select without groups or descriptions costs what it always did.
    $html = gcoRender(Select::make('role')->options(['admin' => 'Admin']));

    expect($html)->toContain('initialOptions: '.gcoJs([['admin', 'Admin']]));
});

it('leaves headings and descriptions out of a remote list', function () {
    $html = gcoRender(
        Select::make('grants')
            ->options(gcoPermissions())
            ->descriptions(['users.view' => 'Read only.'])
            ->getSearchResultsUsing(fn (): array => [])
            ->preload()
    );

    expect($html)->not->toContain('Invoices')->not->toContain('Read only.');
});

it('draws the groups of a native select as optgroups', function () {
    $html = gcoRender(Select::make('grants')->native()->options(['all' => 'Everything', ...gcoPermissions()]));

    expect(preg_replace('/\s+/', ' ', $html))
        ->toMatch('/<option value="all"[^>]*>Everything<\/option> <optgroup label="Invoices"> <option value="invoices.view"/')
        ->toMatch('/View invoices<\/option> <option value="invoices.create"[^>]*>Create invoices<\/option> <\/optgroup> <optgroup label="Users">/')
        ->toMatch('/View users<\/option> <\/optgroup>/');
});

it('draws a heading per group and hands the bulk toggles every grouped option', function () {
    // The toggles and the chips read `values` and `labels`. With the groups
    // declared beside the options they used to see only the flat list — empty
    // when the groups were the only list, so "Select all" selected nothing.
    $html = gcoRender(CheckboxList::make('grants')->options(gcoPermissions())->bulkToggleable());

    expect(substr_count($html, 'data-testid="form-checklist-grants-group"'))->toBe(2)
        ->and($html)->toContain('Invoices')->toContain('Users')
        ->and($html)->toContain('values: '.gcoJs(['invoices.view', 'invoices.create', 'users.view']));
});

it('hands the bulk toggles every key as a string', function () {
    // A ticked box writes "1"; a PHP key that looks like a number used to go
    // over as 1, and `[1].includes("1")` is false.
    $html = gcoRender(CheckboxList::make('ids')->options([1 => 'One', 2 => 'Two'])->bulkToggleable());

    expect($html)->toContain('values: '.gcoJs(['1', '2']));
});

it('lets the search find an option by its description and its heading', function () {
    $html = gcoRender(
        CheckboxList::make('grants')->searchable()
            ->options(gcoPermissions())
            ->descriptions(['invoices.create' => 'Drafts and sends.'])
    );

    expect($html)
        ->toContain('terms: '.gcoJs([
            'invoices.view' => 'View invoices Invoices',
            'invoices.create' => 'Create invoices Drafts and sends. Invoices',
            'users.view' => 'View users Users',
        ]))
        ->toContain("x-show=\"shows('invoices.create')\"")
        ->toContain('x-show="showsAny(');
});

it('keeps the deprecated groups() working beside the options it replaces', function () {
    $field = CheckboxList::make('grants')
        ->options(['legacy' => 'Legacy'])
        ->groups(gcoPermissions());

    // Rendered: the groups. Offered: the groups and the flat list, as before.
    expect($field->isGrouped())->toBeTrue()
        ->and(array_column($field->getOptionSections(), 'label'))->toBe(['Invoices', 'Users'])
        ->and($field->getGroups())->toBe(gcoPermissions())
        ->and($field->offersOption('legacy'))->toBeTrue()
        ->and($field->offersOption('users.view'))->toBeTrue()
        // An empty map leaves the flat list, which is how a caller declined to group.
        ->and(CheckboxList::make('grants')->options(['a' => 'A'])->groups([])->getOptions())->toBe(['a' => 'A'])
        ->and(CheckboxList::make('grants')->options(['a' => 'A'])->isGrouped())->toBeFalse();
});
