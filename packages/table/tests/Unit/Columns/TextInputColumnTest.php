<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use NyonCode\WireCore\Foundation\View\Palette;
use NyonCode\WireTable\Columns\TextInputColumn;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use NyonCode\WireTable\Support\TableClasses;
use Workbench\App\Models\User;

function ticRecord(array $attributes = []): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];
    };

    $record->forceFill($attributes + ['id' => 1]);

    return $record;
}

// ─── Construction & input types ─────────────────────────────────

it('is editable and text type by default', function () {
    $column = TextInputColumn::make('name');

    expect($column)->toBeInstanceOf(TextInputColumn::class)
        ->and($column->isEditable())->toBeTrue()
        ->and($column->getInputType())->toBe('text');
});

it('exposes input type variants', function () {
    expect(TextInputColumn::make('a')->type('search')->getInputType())->toBe('search')
        ->and(TextInputColumn::make('a')->numeric()->getInputType())->toBe('number')
        ->and(TextInputColumn::make('a')->email()->getInputType())->toBe('email')
        ->and(TextInputColumn::make('a')->tel()->getInputType())->toBe('tel')
        ->and(TextInputColumn::make('a')->password()->getInputType())->toBe('password');
});

it('keeps url() as a deprecated spelling of type(\'url\')', function () {
    $column = expectDeprecation(fn () => TextInputColumn::make('a')->url(), 'TextInputColumn::url', 'TextInputColumn::type');

    expect($column->getInputType())->toBe('url');
});

it('integer and decimal set a numeric step', function () {
    expect(TextInputColumn::make('a')->integer()->buildInputAttributes())->toContain('step="1"')
        ->and(TextInputColumn::make('a')->decimal()->buildInputAttributes())->toContain('step="0.01"')
        ->and(TextInputColumn::make('a')->decimal(1)->buildInputAttributes())->toContain('step="0.1"')
        ->and(TextInputColumn::make('a')->decimal(3)->buildInputAttributes())->toContain('step="0.001"');
});

it('money and czk configure decimal formatting', function () {
    $config = TextInputColumn::make('price')->money(2, '.', ',')->getConfig(ticRecord());

    expect($config['type'])->toBe('text')
        ->and($config['decimals'])->toBe(2)
        ->and($config['thousandsSeparator'])->toBe('.')
        ->and($config['decimalSeparator'])->toBe(',');

    $czk = TextInputColumn::make('price')->czk(0)->getConfig(ticRecord());
    expect($czk['decimals'])->toBe(0);
});

// ─── Input attributes & classes ─────────────────────────────────

it('builds input attributes from constraints', function () {
    $attrs = TextInputColumn::make('name')
        ->placeholder('Enter name')
        ->maxLength(50)
        ->minLength(3)
        ->pattern('[A-Z]+')
        ->step('5')
        ->min('10')
        ->max('100')
        ->autocomplete('name')
        ->autofocus()
        ->buildInputAttributes();

    expect($attrs)
        ->toContain('type="text"')
        ->toContain('placeholder="Enter name"')
        ->toContain('maxlength="50"')
        ->toContain('minlength="3"')
        ->toContain('pattern="[A-Z]+"')
        ->toContain('step="5"')
        ->toContain('min="10"')
        ->toContain('max="100"')
        ->toContain('autocomplete="name"')
        ->toContain('autofocus="autofocus"');
});

it('renders min/max/step of "0" (not dropped as falsy)', function () {
    $attrs = TextInputColumn::make('qty')->min('0')->max('0')->step('0')->buildInputAttributes();

    expect($attrs)
        ->toContain('min="0"')
        ->toContain('max="0"')
        ->toContain('step="0"');
});

it('builds input classes with prefix, suffix and custom class', function () {
    $column = TextInputColumn::make('name')->inputClass('custom-cls');

    expect($column->buildInputClasses(false, false))->not->toContain('pl-7')
        ->and($column->buildInputClasses(true, true))
        ->toContain('pl-7')->toContain('pr-8')->toContain('custom-cls');
});

// ─── Validation ─────────────────────────────────────────────────

it('returns valid when there are no rules', function () {
    expect(TextInputColumn::make('name')->validate('x', ticRecord()))
        ->toBe(['valid' => true, 'errors' => []]);
});

it('validates against array rules', function () {
    $column = TextInputColumn::make('age')->rules(['integer', 'min:18']);

    expect($column->validate(25, ticRecord())['valid'])->toBeTrue();

    $fail = $column->validate(10, ticRecord());
    expect($fail['valid'])->toBeFalse()
        ->and($fail['errors'])->not->toBeEmpty();
});

it('required() adds a required rule and rule() appends', function () {
    $column = TextInputColumn::make('name')->required()->rule('string');

    expect($column->getRules(ticRecord()))->toBe(['required', 'string']);

    // required(false) is a no-op
    expect(TextInputColumn::make('x')->required(false)->getRules(ticRecord()))->toBe([]);
});

it('supports closure rules', function () {
    $column = TextInputColumn::make('name')->rules(fn ($record) => ['required']);

    expect($column->getRules(ticRecord()))->toBe(['required']);
});

it('uses custom messages and falls back to label as attribute', function () {
    $column = TextInputColumn::make('email')
        ->label('E-mail address')
        ->rules(['required'])
        ->validationMessages(['email.required' => 'Need it!']);

    $result = $column->validate('', ticRecord());

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'][0])->toBe('Need it!');

    // Explicit validation attribute is honoured too.
    $explicit = TextInputColumn::make('email')
        ->validationAttribute('Email')
        ->rules(['required'])
        ->validate('', ticRecord());
    expect($explicit['valid'])->toBeFalse();
});

// ─── Disabled / readonly state ──────────────────────────────────

it('handles disabled as bool and closure', function () {
    expect(TextInputColumn::make('a')->isDisabled(ticRecord()))->toBeFalse()
        ->and(TextInputColumn::make('a')->disabled()->isDisabled(ticRecord()))->toBeTrue()
        ->and(TextInputColumn::make('a')->disabled(fn ($r) => $r->locked)->isDisabled(ticRecord(['locked' => true])))->toBeTrue();
});

it('handles readonly as bool and closure', function () {
    expect(TextInputColumn::make('a')->isReadonly(ticRecord()))->toBeFalse()
        ->and(TextInputColumn::make('a')->readonly()->isReadonly(ticRecord()))->toBeTrue()
        ->and(TextInputColumn::make('a')->readonly(fn ($r) => $r->locked)->isReadonly(ticRecord(['locked' => true])))->toBeTrue();
});

// ─── canEdit / permissions ──────────────────────────────────────

it('cannot edit when disabled or readonly', function () {
    expect(TextInputColumn::make('a')->disabled()->canEdit(ticRecord()))->toBeFalse()
        ->and(TextInputColumn::make('a')->readonly()->canEdit(ticRecord()))->toBeFalse();
});

it('can edit by default and respects edit permission with no user', function () {
    expect(TextInputColumn::make('a')->canEdit(ticRecord()))->toBeTrue()
        ->and(TextInputColumn::make('a')->editPermission('edit-tasks')->canEdit(ticRecord()))->toBeFalse();
});

// editPermission() asks the Gate, so the super-admin the permission package
// registers on Gate::before — whatever role the application configured it as —
// passes, and a role that merely happens to be called "Super Admin" does not.
it('lets the Gate::before super-admin through, whatever the role is called', function () {
    $user = new class extends User
    {
        public function hasRole($roles, ?string $guard = null): bool
        {
            return $roles === 'Owner';
        }

        public function hasPermissionTo($permission, ?string $guardName = null): bool
        {
            throw PermissionDoesNotExist::create((string) $permission, $guardName ?? 'web');
        }
    };
    Gate::before(fn ($user) => $user->hasRole('Owner') ?: null);
    $this->actingAs($user);

    expect(TextInputColumn::make('a')->editPermission('edit-tasks')->canEdit(ticRecord()))->toBeTrue();
});

it('no longer lets a role named Super Admin past the Gate', function () {
    $user = new class extends User
    {
        public function hasRole($roles, ?string $guard = null): bool
        {
            return $roles === 'Super Admin';
        }
    };
    $this->actingAs($user);

    expect(TextInputColumn::make('a')->editPermission('edit-tasks')->canEdit(ticRecord()))->toBeFalse();
});

it('refuses, without throwing, a permission that does not exist', function () {
    $user = new class extends User
    {
        public function hasRole($roles, ?string $guard = null): bool
        {
            return false;
        }

        public function hasPermissionTo($permission, ?string $guardName = null): bool
        {
            throw PermissionDoesNotExist::create((string) $permission, $guardName ?? 'web');
        }
    };
    $this->actingAs($user);

    expect(TextInputColumn::make('a')->editPermission('edit-tasks')->canEdit(ticRecord()))->toBeFalse();
});

it('asks the permission with the record, so a policy can answer per row', function () {
    Gate::define('edit-tasks', fn ($user, Model $record) => $record->getAttribute('id') === 1);
    $this->actingAs(new TicGateOnlyUser);

    $column = TextInputColumn::make('a')->editPermission('edit-tasks');

    expect($column->canEdit(ticRecord(['id' => 1])))->toBeTrue()
        ->and($column->canEdit(ticRecord(['id' => 2])))->toBeFalse()
        ->and($column->getInlineEditAbility())->toBe('edit-tasks');
});

it('falls back to the can() gate check', function () {
    // A user with *no* permission package on it, which is the whole point of
    // this test: `canEdit()` reaches for `hasRole()` and `hasPermissionTo()`
    // first, and only a user that has neither gets as far as the gate. The
    // workbench user used to stand in here and stopped being able to the day it
    // took the permission trait — which made this pass for a reason it was never
    // about.
    Gate::define('edit-tasks', fn ($user) => true);
    $this->actingAs(new TicGateOnlyUser);

    expect(TextInputColumn::make('a')->editPermission('edit-tasks')->canEdit(ticRecord()))->toBeTrue();
});

it('denies when the user has no authorization methods', function () {
    $user = new GenericUser(['id' => 1]);
    $this->actingAs($user);

    expect(TextInputColumn::make('a')->editPermission('edit-tasks')->canEdit(ticRecord()))->toBeFalse();
});

// ─── Save / load formatting ─────────────────────────────────────

it('trims and nullifies empty values on save', function () {
    $column = TextInputColumn::make('name')->nullable();

    expect($column->dehydrateState('  hi  ', ticRecord()))->toBe('hi')
        ->and($column->dehydrateState('   ', ticRecord()))->toBeNull();

    expect(TextInputColumn::make('name')->trim(false)->dehydrateState(' keep ', ticRecord()))->toBe(' keep ');
});

it('parses formatted numbers back to floats on save', function () {
    $column = TextInputColumn::make('price')->money(2, ' ', ',');

    expect($column->dehydrateState('1 234,50', ticRecord()))->toBe(1234.5)
        ->and($column->dehydrateState('', ticRecord()))->toBe('');
});

it('reads an amount grouped the other way round', function () {
    // The column used to strip the thousands separator by name and leave every
    // other one standing: '1.234,50' became '1.234.50' and saved as 1.234 — a
    // thousandfold loss, on the value a paste from a spreadsheet produces.
    $column = TextInputColumn::make('price')->money(2, ' ', ',');

    expect($column->dehydrateState('1.234,50', ticRecord()))->toBe(1234.5)
        // A lone dot in a comma format is the decimal point — the numeric keypad.
        ->and($column->dehydrateState('1234.50', ticRecord()))->toBe(1234.5)
        ->and($column->dehydrateState('-1 234,50', ticRecord()))->toBe(-1234.5)
        ->and($column->dehydrateState('nonsense', ticRecord()))->toBeNull();
});

it('writes the same figure whether the cell is editable or read-only', function () {
    // Both paths go through the one owner now; they used to be two calls that
    // could drift apart.
    $column = TextInputColumn::make('price')->money(2, ' ', ',');

    expect($column->formatForDisplay(1234.5, ticRecord()))
        ->toBe($column->hydrateState(1234.5, ticRecord()));
});

it('applies case transforms and before-save formatter', function () {
    expect(TextInputColumn::make('a')->uppercase()->dehydrateState('abc', ticRecord()))->toBe('ABC')
        ->and(TextInputColumn::make('a')->lowercase()->dehydrateState('ABC', ticRecord()))->toBe('abc')
        ->and(TextInputColumn::make('a')->beforeSave(fn ($v) => $v.'!')->dehydrateState('x', ticRecord()))->toBe('x!');
});

it('formats numbers and runs the after-load formatter on load', function () {
    $column = TextInputColumn::make('price')->money(2, ' ', ',');
    expect($column->hydrateState(1234.5, ticRecord()))->toBe('1 234,50');

    $custom = TextInputColumn::make('name')->afterLoad(fn ($v) => strtoupper((string) $v));
    expect($custom->hydrateState('hi', ticRecord()))->toBe('HI');
});

it('formats values for readonly display', function () {
    expect(TextInputColumn::make('a')->displayFormat(fn ($v) => "#$v")->formatForDisplay('x', ticRecord()))->toBe('#x')
        ->and(TextInputColumn::make('p')->money(2)->formatForDisplay(99.9, ticRecord()))->toBe('99,90')
        ->and(TextInputColumn::make('a')->formatForDisplay('plain', ticRecord()))->toBe('plain')
        ->and(TextInputColumn::make('a')->formatForDisplay(null, ticRecord()))->toBe('');
});

// ─── Callbacks getters ──────────────────────────────────────────

it('stores save callbacks and formatters', function () {
    $after = fn () => null;
    $save = fn () => null;
    $before = fn () => null;

    $column = TextInputColumn::make('a')
        ->afterStateUpdated($after)
        ->saveUsing($save)
        ->beforeSave($before);

    expect($column->getAfterStateUpdatedCallback())->toBe($after)
        ->and($column->getSaveCallback())->toBe($save)
        ->and($column->getBeforeSaveFormatter())->toBe($before);
});

// ─── Blade getters & save behaviour flags ───────────────────────

it('exposes blade getters and save behaviour flags', function () {
    $column = TextInputColumn::make('a')
        ->inputPrefix('$')
        ->inputSuffix('kg')
        ->helperText('hint')
        ->saveOnBlur(false)
        ->saveOnEnter(false)
        ->liveValidation(true, 250);

    expect($column->getInputPrefix())->toBe('$')
        ->and($column->getInputSuffix())->toBe('kg')
        ->and($column->getHelperText())->toBe('hint')
        ->and($column->shouldSaveOnBlur())->toBeFalse()
        ->and($column->shouldSaveOnEnter())->toBeFalse()
        ->and($column->hasLiveValidation())->toBeTrue()
        ->and($column->getLiveDebounce())->toBe(250);
});

// ─── Config export ──────────────────────────────────────────────

it('exports a full config array', function () {
    $config = TextInputColumn::make('name')
        ->maxLength(10)
        ->minLength(2)
        ->pattern('x')
        ->required()
        ->getConfig(ticRecord());

    expect($config)->toMatchArray([
        'name' => 'name',
        'type' => 'text',
        'canEdit' => true,
        'isDisabled' => false,
        'isReadonly' => false,
        'maxLength' => 10,
        'minLength' => 2,
        'pattern' => 'x',
        'hasRules' => true,
    ]);
});

// ─── Cell rendering ─────────────────────────────────────────────

it('renders an editable cell when editing is allowed', function () {
    $html = TextInputColumn::make('name')->renderCell(ticRecord(['name' => 'Ada']));

    expect($html)->toContain('Ada');
});

it('renders a readonly cell when editing is not allowed', function () {
    $html = TextInputColumn::make('name')->disabled()->renderCell(ticRecord(['name' => 'Ada']));

    expect($html)->toContain('Ada');
});

it('renders nothing when the column is not viewable', function () {
    Gate::define('view-secret', fn () => false);

    $html = TextInputColumn::make('name')->authorize('view-secret')->renderCell(ticRecord(['name' => 'Ada']));

    expect($html)->toBe('');
});

/** A user the gate is the only thing that can answer for. */
class TicGateOnlyUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

function editableCell(): string
{
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 1, 'name' => 'Alice']);

    return (string) TextInputColumn::make('name')->helperText('Nápověda')->renderCell($record);
}

it('lays the validation message under the input as plain text, no wider than it', function () {
    $column = TextInputColumn::make('name')->helperText('Nápověda');
    $panel = $column->renderCellPanel();

    preg_match('/<p[^>]*x-ref="error"[^>]*>/', $panel, $message);

    // In the column's template, copied into the cell the first time it needs it,
    // so the row can grow around it; `w-0 min-w-full` is what keeps a long
    // message from widening the column. What the row does with it — and that
    // nothing in the row moves — is a browser fact the driver checks.
    expect($message[0] ?? '')->toContain('data-cell-error')
        ->toContain('data-testid="table-editable-error"')
        ->toContain('w-0 min-w-full whitespace-normal break-words')
        ->not->toContain('shadow')
        ->not->toContain('bg-')
        ->and($panel)->not->toContain('x-teleport')
        ->toContain('<template data-cell-decor-template="text-input:name"');
});

it('leaves the cell an empty slot for its state markup, after the input', function () {
    $html = editableCell();

    expect($html)->toContain('<span data-cell-decor="text-input:name" class="contents"></span>')
        ->not->toContain('x-ref="error"')
        ->not->toContain('x-show="saving"')
        ->not->toContain('x-show="success"')
        ->and(strpos($html, 'data-cell-input'))->toBeLessThan(strpos($html, 'data-cell-decor='));
});

it('binds the input from the cell controller, not with a directive per attribute', function () {
    preg_match('/<input[^>]*>/', editableCell(), $input);

    // wireEditableCell::bindInput() owns all of these now — a directive left
    // behind would bind twice. The state colours ride on the column's template.
    expect($input[0] ?? '')->toContain('data-cell-input')
        ->not->toContain('x-model')
        ->not->toContain(':readonly')
        ->not->toContain(':class')
        ->not->toContain('@blur')
        ->not->toContain('@keydown')
        ->and(TextInputColumn::make('name')->renderCellPanel())
        ->toContain('data-error-class="'.Palette::getFieldStateClasses().'"')
        ->toContain('data-success-class="'.Palette::getFieldStateClasses('success').'"');
});

it('draws no state template for a column with a view of its own, nor for one nobody may see', function (string $case) {
    $column = TextInputColumn::make('name');
    $column = $case === 'own view' ? $column->view('custom.cell') : $column->hidden();

    expect($column->renderCellPanel())->toBe('');
})->with(['own view', 'hidden']);

it('tells the row how many lines the message takes', function () {
    expect(editableCell())->toContain(':data-error-lines="errorLines || null"');
});

it('keeps the helper text wrapping in the input and its space while an error shows', function () {
    expect(editableCell())->toMatch('/<p :class="error && \'invisible\'" class="[^"]*w-0 min-w-full whitespace-normal break-words/')
        ->not->toContain('x-show="!error"');
});

it('keeps the get*() save-behaviour getters as deprecated aliases', function () {
    $column = TextInputColumn::make('a')->saveOnBlur(false)->saveOnEnter(false)->liveValidation();

    expect(expectDeprecation(fn () => $column->getSaveOnBlur(), 'TextInputColumn::getSaveOnBlur', 'TextInputColumn::shouldSaveOnBlur'))->toBeFalse()
        ->and(expectDeprecation(fn () => $column->getSaveOnEnter(), 'TextInputColumn::getSaveOnEnter', 'TextInputColumn::shouldSaveOnEnter'))->toBeFalse()
        ->and(expectDeprecation(fn () => $column->getLiveValidation(), 'TextInputColumn::getLiveValidation', 'TextInputColumn::hasLiveValidation'))->toBeTrue();
});

it('takes a Closure for the helper text and for required()', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };

    $column = TextInputColumn::make('a')
        ->helperText(fn () => 'Shown under the input')
        ->required(fn ($record) => $record->strict === true)
        ->rule('max:5');

    expect($column->getHelperText())->toBe('Shown under the input')
        ->and($column->getRules((clone $record)->forceFill(['strict' => true])))->toBe(['required', 'max:5'])
        ->and($column->getRules((clone $record)->forceFill(['strict' => false])))->toBe(['max:5'])
        ->and(TextInputColumn::make('a')->required()->required(fn () => true)->getRules($record))->toBe(['required']);
});

it('keeps an editable cell to its value and four directives', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 1, 'name' => 'Alice']);
    $html = (string) TextInputColumn::make('name')->renderCell($record);

    preg_match_all('/\s(x-[a-z.:-]+|:[a-z-]+|@[a-z.-]+|wire:[a-z.:-]+)=?/', $html, $directives);

    // Each directive is start-up work on every cell of the page, and a grid has
    // thousands: the spinner, check and message live in the column's template
    // and the input is bound from the controller (see wireEditableCell). Was
    // ~2 kB and seventeen directives a cell before that. No `wire:` attribute
    // either: each one costs Livewire a sibling walk per cell at start-up. And
    // `x-ignore`: the cell starts on the first event (core editable/deferred.js).
    expect($directives[1])->toBe(['x-ignore', 'x-data', ':data-error-lines'])
        ->and(strlen($html))->toBeLessThan(950);
});

it('draws a number cell without the browser stepper, which a click into the cell would hit', function () {
    $stepperless = TableClasses::get('wt-input-number');

    expect($stepperless)->toContain('[appearance:textfield]')
        ->and(TextInputColumn::make('qty')->numeric()->buildInputClasses(false, false))->toContain($stepperless)
        ->and(TextInputColumn::make('price')->decimal(2)->buildInputClasses(false, false))->toContain($stepperless)
        ->and(TextInputColumn::make('note')->buildInputClasses(false, false))->not->toContain($stepperless);
});
