<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Action;

// ─── Divider ────────────────────────────────────────────────────────────────

it('can create a divider action', function () {
    $divider = Action::divider();

    expect($divider->isDivider())->toBeTrue()
        ->and($divider->getName())->toBe('__divider__');
});

it('is not a divider by default', function () {
    expect(Action::make('edit')->isDivider())->toBeFalse();
});

// ─── URL ────────────────────────────────────────────────────────────────────

it('can set url as string', function () {
    $action = Action::make('view')->url('/users/1');

    $model = Mockery::mock(Model::class);

    expect($action->getUrl($model))->toBe('/users/1');
});

it('can set url as closure', function () {
    $action = Action::make('view')->url(fn ($record) => '/users/'.$record->getKey());

    $model = Mockery::mock(Model::class);
    $model->shouldReceive('getKey')->andReturn(42);

    expect($action->getUrl($model))->toBe('/users/42');
});

it('returns null url when not set', function () {
    $model = Mockery::mock(Model::class);

    expect(Action::make('test')->getUrl($model))->toBeNull();
});

it('can open url in new tab', function () {
    $action = Action::make('view')->url('/users/1', openInNewTab: true);

    expect($action->shouldOpenUrlInNewTab())->toBeTrue();
});

it('does not open url in new tab by default', function () {
    $action = Action::make('view')->url('/users/1');

    expect($action->shouldOpenUrlInNewTab())->toBeFalse();
});

// A record-less surface (the table's empty state) renders the same action
// object with no row to hand it. A static URL is record-independent and must
// still resolve; a per-record closure has nothing to receive and stays null
// rather than being called with null.
it('resolves a static url without a record', function () {
    expect(Action::make('create')->url('/posts/create')->getUrl())->toBe('/posts/create');
});

it('leaves a per-record url closure unresolved without a record', function () {
    $action = Action::make('view')->url(fn ($record) => '/users/'.$record->getKey());

    expect($action->getUrl())->toBeNull();
});

it('drops a previously set closure url when a static url replaces it', function () {
    $action = Action::make('view')
        ->url(fn ($record) => '/users/'.$record->getKey())
        ->url('/users');

    expect($action->getUrl())->toBe('/users');
});

it('drops a previously set static url when a closure url replaces it', function () {
    $action = Action::make('view')
        ->url('/users')
        ->url(fn ($record) => '/users/'.$record->getKey());

    expect($action->getUrl())->toBeNull();
});

// ─── Render Data ─────────────────────────────────────────────────────────────

it('builds solid button render data from canonical size and color resolvers', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 1]);

    $data = Action::make('approve')
        ->color('success')
        ->size('md')
        ->toButtonRenderArray($record);

    expect($data['classes'])->toContain('px-3 py-2 text-sm gap-2')
        ->and($data['classes'])->toContain('bg-emerald-700 text-white hover:bg-emerald-800 focus:ring-emerald-500 dark:bg-emerald-400 dark:text-gray-950 dark:hover:bg-emerald-300');
});

it('does not pre-escape the button label (the view escapes it once)', function () {
    // Regression M3: toButtonRenderArray e()'d the label and the button-content
    // view echoes it again through {{ }}, double-encoding "&" to "&amp;amp;".
    $data = Action::make('edit')->label('Save & Close')->toButtonRenderArray();

    expect($data['label'])->toBe('Save & Close');
});

it('builds outlined button render data from canonical resolvers', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 1]);

    $data = Action::make('edit')
        ->outlined()
        ->color('primary')
        ->size('sm')
        ->toButtonRenderArray($record);

    expect($data['classes'])->toContain('px-2.5 py-1.5 text-sm gap-1.5')
        ->and($data['classes'])->toContain('border border-primary-600 text-primary-600 hover:bg-primary-50 focus:ring-primary-500 dark:border-primary-400 dark:text-primary-400 dark:hover:bg-primary-900/20');
});

it('builds icon button render data from canonical icon button resolver', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 1]);

    $data = Action::make('delete')
        ->icon('trash')
        ->iconButton()
        ->color('danger')
        ->size('lg')
        ->toButtonRenderArray($record);

    expect($data['classes'])->toContain('p-2.5')
        ->and($data['classes'])->toContain('text-red-700 hover:bg-red-50 focus:ring-red-500 dark:text-red-400 dark:hover:bg-red-900/20')
        ->and($data['iconHtml'])->toContain('w-5 h-5');
});

it('builds quiet button render data (neutral at rest, color on intent)', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 1]);

    $data = Action::make('edit')->quiet()->color('primary')->toButtonRenderArray($record);

    expect($data['classes'])->toContain('text-gray-600')
        ->and($data['classes'])->toContain('hover:text-primary-600')
        ->and($data['classes'])->toContain('focus:ring-primary-500')
        ->and($data['classes'])->not->toContain('bg-primary-600'); // no solid fill
});

it('honors ->solid() as an escape hatch under a quiet table', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 1]);

    $data = Action::make('approve')->quiet()->solid()->color('success')->toButtonRenderArray($record);

    // solid() wins: the filled button returns, quiet is ignored.
    expect($data['classes'])->toContain('bg-emerald-700 text-white');
});

it('leaves outlined and icon buttons unaffected by quiet', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 1]);

    $outlined = Action::make('edit')->quiet()->outlined()->color('primary')->toButtonRenderArray($record);
    $icon = Action::make('delete')->quiet()->icon('trash')->iconButton()->color('danger')->toButtonRenderArray($record);

    expect($outlined['classes'])->toContain('border border-primary-600')
        ->and($icon['classes'])->toContain('text-red-700 hover:bg-red-50');
});

// ─── Full render() with record-aware visibility ──────────────────────────────
// Regression: a direct row action (rendered through the button view, not a
// dropdown) with a `$record`-aware visible()/hidden() closure fataled because
// button.blade.php called $action->isHidden() without the row record.

it('renders a direct row action with a record-aware visible() closure without fataling', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 7, 'status' => 'open']);

    $action = Action::make('editCabinet')
        ->label('Edit cabinet')
        ->visible(fn ($record) => $record->status === 'open');

    $html = $action->render($record);

    expect($html)->toContain('data-testid="action-editCabinet"')
        ->and($html)->toContain('Edit cabinet');
});

it('renders nothing for a direct row action hidden by its record', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 7, 'status' => 'closed']);

    // render() gates on canExecute($record); a closed record hides it entirely.
    $action = Action::make('editCabinet')
        ->visible(fn ($record) => $record->status === 'open');

    expect($action->render($record))->toBe('');
});

it('renders a direct row action with a record-aware hidden() closure without fataling', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 7, 'is_locked' => false]);

    $action = Action::make('editFree')
        ->label('Edit free')
        ->hidden(fn ($record) => $record->is_locked);

    expect($action->render($record))->toContain('data-testid="action-editFree"');
});

it('uses the record-resolved label for the aria-label of a URL row action', function () {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->forceFill(['id' => 7, 'name' => 'Cabinet A']);

    $action = Action::make('open')
        ->label(fn ($record) => "Open {$record->name}")
        ->url(fn ($record) => '/cabinets/'.$record->getKey());

    $html = $action->render($record);

    expect($html)->toContain('aria-label="Open Cabinet A"')
        ->and($html)->toContain('href="/cabinets/7"');
});

it('renders without a record, as a link when the url is static', function () {
    $html = Action::make('create')
        ->label('Create post')
        ->url('/posts/create')
        ->render();

    expect($html)->toContain('href="/posts/create"')
        ->and($html)->toContain('Create post');
});

it('renders without a record as a button when the url needs one', function () {
    $html = Action::make('create')
        ->label('Create post')
        ->url(fn ($record) => '/posts/'.$record->getKey())
        ->render();

    expect($html)->not->toContain('href=')
        ->and($html)->toContain('Create post');
});

// ─── Quiet / Solid presentation ─────────────────────────────────────────────

it('is not quiet or solid by default', function () {
    $action = Action::make('test');
    expect($action->isQuiet())->toBeFalse()
        ->and($action->isSolid())->toBeFalse();
});

it('can be flagged quiet and solid', function () {
    expect(Action::make('test')->quiet()->isQuiet())->toBeTrue()
        ->and(Action::make('test')->solid()->isSolid())->toBeTrue();
});

// ─── Icon Button ────────────────────────────────────────────────────────────

it('is not an icon button by default', function () {
    expect(Action::make('test')->isIconButton())->toBeFalse();
});

it('can be set as icon button', function () {
    expect(Action::make('test')->iconButton()->isIconButton())->toBeTrue();
});

// ─── Hide Label ─────────────────────────────────────────────────────────────

it('does not hide label by default', function () {
    expect(Action::make('test')->isLabelHidden())->toBeFalse();
});

it('can hide label', function () {
    expect(Action::make('test')->hiddenLabel()->isLabelHidden())->toBeTrue()
        ->and(Action::make('test')->hiddenLabel()->hiddenLabel(false)->isLabelHidden())->toBeFalse();
});

it('keeps hideLabel(), onlyIcon() and isHideLabel() as deprecated aliases', function () {
    expect(expectDeprecation(fn () => Action::make('test')->hideLabel(), 'Action::hideLabel', 'Action::hiddenLabel')->isLabelHidden())->toBeTrue()
        ->and(expectDeprecation(fn () => Action::make('test')->onlyIcon(), 'Action::onlyIcon', 'Action::hiddenLabel')->isLabelHidden())->toBeTrue()
        ->and(expectDeprecation(fn () => Action::make('test')->hiddenLabel()->isHideLabel(), 'Action::isHideLabel', 'Action::isLabelHidden'))->toBeTrue();
});

it('renders a hidden label as the icon alone', function () {
    $record = new class extends Model {};
    $data = Action::make('edit')->label('Edit')->icon('pencil')->hiddenLabel()->toButtonRenderArray($record);

    expect($data['label'])->toBe('')
        ->and($data['hideLabel'])->toBeTrue();
});

it('keeps getRenderData() as a deprecated alias of toButtonRenderArray()', function () {
    $record = new class extends Model {};
    $action = Action::make('edit')->color('primary');

    $data = expectDeprecation(fn () => $action->getRenderData($record), 'Action::getRenderData', 'Action::toButtonRenderArray');

    expect($data)->toEqual($action->toButtonRenderArray($record));
});
