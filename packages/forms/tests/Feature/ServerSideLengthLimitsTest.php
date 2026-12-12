<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\CodeEditor;
use NyonCode\WireForms\Components\MarkdownEditor;
use NyonCode\WireForms\Components\MoneyInput;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\RichEditor;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Concerns\WithActions;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;
use NyonCode\WireForms\Validation\Rules\CharacterLength;

/*
 * A field's limits hold on the server, not only in the browser.
 *
 * `maxLength()` rendered `maxlength` and added no rule, so a request the
 * browser did not build — a crafted Livewire update, a script, a browser with
 * the attribute removed — saved text of any length: a Textarea capped at 500
 * stored 900 characters, a TextInput capped at 255 stored 400. The same held
 * for `minLength()`, for the editors' `maxLength()`, and for `minValue()` /
 * `maxValue()` on a number input. Each is checked here through both doors a
 * form's state leaves by: `Form::save()` and an action modal.
 */

class SllPost extends Model
{
    protected $table = 'sll_posts';

    protected $guarded = [];

    public $timestamps = false;
}

class SllFormHost extends Component
{
    use WithForms;

    /** @var Closure(): array<int, mixed> */
    public static Closure $schema;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema((self::$schema)())->model(SllPost::class);
    }

    public function mount(): void
    {
        $this->form->fill([]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function check(): void
    {
        $this->form->validate();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

class SllActionHost extends Component
{
    use WithActions;

    /** @var Closure(): array<int, mixed> */
    public static Closure $schema;

    protected function actions(): array
    {
        return [
            Action::make('write')
                ->form((self::$schema)())
                ->action(fn (array $data) => SllPost::query()->create($data)),
        ];
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-wire-actions::modal-host :component="$this" />
            </div>
        BLADE;
    }
}

beforeEach(function () {
    Schema::dropIfExists('sll_posts');
    Schema::create('sll_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title')->nullable();
        $table->text('note')->nullable();
    });
});

afterEach(function () {
    Schema::dropIfExists('sll_posts');
});

// ─── The reported cases, through both doors ─────────────────────────

dataset('reported limits', [
    'TextInput maxLength(255), 400 characters' => [fn () => TextInput::make('title')->maxLength(255), 'title', 255, 400],
    'Textarea maxLength(500), 900 characters' => [fn () => Textarea::make('note')->maxLength(500), 'note', 500, 900],
]);

it('refuses text past maxLength() on a form save, and stores nothing', function (Closure $field, string $name, int $limit, int $sent) {
    SllFormHost::$schema = fn (): array => [$field()];

    Livewire::test(SllFormHost::class)
        ->set("data.{$name}", str_repeat('a', $sent))
        ->call('save')
        ->assertHasErrors(["data.{$name}" => 'max']);

    expect(SllPost::query()->count())->toBe(0);
})->with('reported limits');

it('saves text exactly at maxLength() on a form save', function (Closure $field, string $name, int $limit) {
    SllFormHost::$schema = fn (): array => [$field()];

    Livewire::test(SllFormHost::class)
        ->set("data.{$name}", str_repeat('a', $limit))
        ->call('save')
        ->assertHasNoErrors();

    expect(mb_strlen((string) SllPost::query()->sole()->{$name}))->toBe($limit);
})->with('reported limits');

it('refuses text past maxLength() in an action modal form, and stores nothing', function (Closure $field, string $name, int $limit, int $sent) {
    SllActionHost::$schema = fn (): array => [$field()];

    Livewire::test(SllActionHost::class)
        ->call('mountAction', 'write')
        ->set("mountedActions.0.data.{$name}", str_repeat('a', $sent))
        ->call('callMountedAction')
        ->assertHasErrors(["mountedActions.0.data.{$name}" => 'max']);

    expect(SllPost::query()->count())->toBe(0);
})->with('reported limits');

it('saves text exactly at maxLength() in an action modal form', function (Closure $field, string $name, int $limit) {
    SllActionHost::$schema = fn (): array => [$field()];

    Livewire::test(SllActionHost::class)
        ->call('mountAction', 'write')
        ->set("mountedActions.0.data.{$name}", str_repeat('a', $limit))
        ->call('callMountedAction')
        ->assertHasNoErrors();

    expect(mb_strlen((string) SllPost::query()->sole()->{$name}))->toBe($limit);
})->with('reported limits');

// ─── minLength() ────────────────────────────────────────────────────

it('refuses text shorter than minLength() and takes text at it', function (Closure $field) {
    SllFormHost::$schema = fn (): array => [$field()];

    Livewire::test(SllFormHost::class)
        ->set('data.title', 'ab')
        ->call('check')
        ->assertHasErrors(['data.title' => 'min'])
        ->set('data.title', 'abc')
        ->call('check')
        ->assertHasNoErrors();
})->with([
    'TextInput' => [fn () => TextInput::make('title')->minLength(3)],
    'Textarea' => [fn () => Textarea::make('title')->minLength(3)],
]);

it('does not call an optional field left empty too short', function (mixed $empty) {
    SllFormHost::$schema = fn (): array => [TextInput::make('title')->minLength(3)];

    Livewire::test(SllFormHost::class)
        ->set('data.title', $empty)
        ->call('check')
        ->assertHasNoErrors();
})->with(['null' => [null], 'empty string' => ['']]);

it('still requires a required field that has a minLength()', function () {
    SllFormHost::$schema = fn (): array => [TextInput::make('title')->required()->minLength(3)];

    Livewire::test(SllFormHost::class)
        ->set('data.title', null)
        ->call('check')
        ->assertHasErrors(['data.title' => 'required']);
});

// ─── Precedence and resolution ──────────────────────────────────────

it('lets a bound written in rules() win over the derived one, without a duplicate', function () {
    $field = TextInput::make('title')->rules(['max:10', 'min:2'])->minLength(1)->maxLength(20);

    expect($field->getValidationRules())->toBe(['max:10', 'min:2']);

    SllFormHost::$schema = fn (): array => [TextInput::make('title')->rules(['max:10'])->maxLength(20)];

    Livewire::test(SllFormHost::class)
        ->set('data.title', str_repeat('a', 11))
        ->call('check')
        ->assertHasErrors(['data.title' => 'max'])
        ->set('data.title', str_repeat('a', 10))
        ->call('check')
        ->assertHasNoErrors();
});

it('reads a pipe-delimited rule string when deciding precedence', function () {
    expect(TextInput::make('title')->rules('required|between:2,8')->maxLength(20)->getValidationRules())
        ->toBe(['required|between:2,8']);
});

it('resolves a Closure maxLength() against the state validation runs on', function () {
    SllFormHost::$schema = fn (): array => [
        TextInput::make('note')->dehydrated(false),
        TextInput::make('title')->maxLength(fn (callable $get): int => $get('note') === 'short' ? 3 : 10),
    ];

    Livewire::test(SllFormHost::class)
        ->set('data.title', 'abcd')
        ->call('check')
        ->assertHasNoErrors()
        ->set('data.note', 'short')
        ->call('check')
        ->assertHasErrors(['data.title' => 'max']);
});

it('renders a Closure limit as the attribute it resolves to', function () {
    $field = TextInput::make('title')->minLength(fn (): int => 2)->maxLength(fn (): int => 8);

    expect($field->getMinLength())->toBe(2)
        ->and($field->getMaxLength())->toBe(8);
});

it('adds no rule when a Closure limit resolves to null', function () {
    expect(TextInput::make('title')->maxLength(fn (): ?int => null)->getValidationRules())->toBe([]);
});

it('counts the digits of an int state rather than refusing it as not a string', function () {
    SllFormHost::$schema = fn (): array => [TextInput::make('title')->maxLength(4)];

    Livewire::test(SllFormHost::class)
        ->set('data.title', 2026)
        ->call('check')
        ->assertHasNoErrors()
        ->set('data.title', 20260)
        ->call('check')
        ->assertHasErrors(['data.title' => 'max']);
});

it('counts characters, not the value, when the field also carries a numeric rule', function () {
    // Next to `numeric`, Laravel's own `max:5` would cap the value at five and
    // refuse every five-digit postal code.
    SllFormHost::$schema = fn (): array => [TextInput::make('title')->rules(['numeric'])->maxLength(5)->minLength(3)];

    Livewire::test(SllFormHost::class)
        ->set('data.title', '12345')
        ->call('check')
        ->assertHasNoErrors()
        ->set('data.title', '123456')
        ->call('check')
        ->assertHasErrors(['data.title'])
        ->set('data.title', '12')
        ->call('check')
        ->assertHasErrors(['data.title']);
});

it("uses the field's own min / max messages on the character-count rule", function () {
    SllFormHost::$schema = fn (): array => [
        TextInput::make('title')->rules(['numeric'])->maxLength(2)->validationMessages(['max' => 'At most :max digits.']),
    ];

    Livewire::test(SllFormHost::class)
        ->set('data.title', '123')
        ->call('check')
        ->assertSee('At most 2 digits.');
});

// ─── The editors ────────────────────────────────────────────────────

it('holds an editor to its maxLength()', function (Closure $field) {
    SllFormHost::$schema = fn (): array => [$field()];

    Livewire::test(SllFormHost::class)
        ->set('data.note', str_repeat('a', 11))
        ->call('check')
        ->assertHasErrors(['data.note'])
        ->set('data.note', str_repeat('a', 10))
        ->call('check')
        ->assertHasNoErrors();
})->with([
    'MarkdownEditor' => [fn () => MarkdownEditor::make('note')->maxLength(10)],
    'CodeEditor' => [fn () => CodeEditor::make('note')->maxLength(10)],
    'RichEditor' => [fn () => RichEditor::make('note')->maxLength(10)],
    'TiptapEditor' => [fn () => TiptapEditor::make('note')->maxLength(10)],
]);

it('counts the text of rich content, not its markup', function (Closure $field, string $atLimit, string $pastLimit) {
    SllFormHost::$schema = fn (): array => [$field()];

    Livewire::test(SllFormHost::class)
        ->set('data.note', $atLimit)
        ->call('check')
        ->assertHasNoErrors()
        ->set('data.note', $pastLimit)
        ->call('check')
        ->assertHasErrors(['data.note']);
})->with([
    'RichEditor HTML' => [
        fn () => RichEditor::make('note')->maxLength(10),
        '<p><strong>Tom &amp;</strong></p><p>Jerry</p>',
        '<p>Tom &amp; Jerry</p>',
    ],
    'TiptapEditor JSON' => [
        fn () => TiptapEditor::make('note')->outputJson()->maxLength(5),
        json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hello'], 'stray']]]]),
        json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hello!']]]]]),
    ],
    'TiptapEditor minLength' => [
        fn () => TiptapEditor::make('note')->minLength(3),
        '<p>abc</p>',
        '<p>ab</p>',
    ],
]);

it('refuses a list sent to a rich editor', function () {
    SllFormHost::$schema = fn (): array => [RichEditor::make('note')->maxLength(10)];

    Livewire::test(SllFormHost::class)
        ->set('data.note', ['a', 'b'])
        ->call('check')
        ->assertHasErrors(['data.note']);
});

// ─── Repeater and Builder items ─────────────────────────────────────

it('holds a field inside a repeater row to its maxLength()', function () {
    $repeater = Repeater::make('rows')->schema([TextInput::make('label')->maxLength(5)]);

    expect($repeater->getItemValidationRules())->toBe(['label' => ['max:5']]);

    SllFormHost::$schema = fn (): array => [Repeater::make('rows')->schema([Textarea::make('label')->maxLength(5)])];

    Livewire::test(SllFormHost::class)
        ->set('data.rows', [['label' => 'abcdef'], ['label' => 'abcde']])
        ->call('check')
        ->assertHasErrors(['data.rows.0.label' => 'max'])
        ->assertHasNoErrors(['data.rows.1.label'])
        ->set('data.rows', [['label' => 'abcde']])
        ->call('check')
        ->assertHasNoErrors();
});

it('holds a field inside a builder block to its maxLength()', function () {
    $builder = Builder::make('content')->blocks([
        Block::make('heading')->schema([TextInput::make('text')->maxLength(5)]),
    ]);

    expect($builder->getItemValidationRules())->toBe(['data.text' => ['max:5']]);

    SllFormHost::$schema = fn (): array => [Builder::make('content')->blocks([
        Block::make('heading')->schema([TextInput::make('text')->maxLength(5)]),
    ])];

    Livewire::test(SllFormHost::class)
        ->set('data.content', [['type' => 'heading', 'data' => ['text' => 'abcdef']]])
        ->call('check')
        ->assertHasErrors(['data.content.0.data.text' => 'max'])
        ->set('data.content', [['type' => 'heading', 'data' => ['text' => 'abcde']]])
        ->call('check')
        ->assertHasNoErrors();
});

// ─── minValue() / maxValue() on a number input ──────────────────────

it('holds a number input to its minValue() and maxValue()', function (Closure $field) {
    SllFormHost::$schema = fn (): array => [$field()];

    Livewire::test(SllFormHost::class)
        ->set('data.title', '101')
        ->call('check')
        ->assertHasErrors(['data.title' => 'max'])
        ->set('data.title', '-1')
        ->call('check')
        ->assertHasErrors(['data.title' => 'min'])
        ->set('data.title', '100')
        ->call('check')
        ->assertHasNoErrors()
        ->set('data.title', '0')
        ->call('check')
        ->assertHasNoErrors()
        ->set('data.title', null)
        ->call('check')
        ->assertHasNoErrors();
})->with([
    'numeric()' => [fn () => TextInput::make('title')->numeric()->minValue(0)->maxValue(100)],
    'integer()' => [fn () => TextInput::make('title')->integer()->minValue(0)->maxValue(fn (): int => 100)],
]);

it('refuses text in a number input that has a range', function () {
    SllFormHost::$schema = fn (): array => [TextInput::make('title')->numeric()->maxValue(100)];

    Livewire::test(SllFormHost::class)
        ->set('data.title', 'abc')
        ->call('check')
        ->assertHasErrors(['data.title' => 'numeric']);
});

it('keeps a numeric range and a character limit apart on one number input', function () {
    expect(TextInput::make('title')->numeric()->maxValue(1000)->maxLength(3)->required()->getValidationRules())
        ->sequence(
            fn ($rule) => $rule->toBe('required'),
            fn ($rule) => $rule->toBe('numeric'),
            fn ($rule) => $rule->toBe('max:1000'),
            fn ($rule) => $rule->toBeInstanceOf(CharacterLength::class),
        );
});

it('derives no range rule where min / max cannot be compared as numbers', function (Closure $field) {
    expect($field()->getValidationRules())->toBe([]);
})->with([
    'a text input' => [fn () => TextInput::make('title')->minValue(0)->maxValue(10)],
    'a date input' => [fn () => TextInput::make('title')->type('date')->minValue('2026-01-01')],
    'a number input with a date-like bound' => [fn () => TextInput::make('title')->numeric()->minValue('2026-01-01')],
]);

it('lets a declared numeric rule and bound stand for the derived ones', function () {
    expect(TextInput::make('title')->numeric()->rules(['nullable', 'integer', 'max:5'])->minValue(1)->maxValue(10)->getValidationRules())
        ->toBe(['nullable', 'integer', 'max:5', 'min:1']);
});

it('leaves the range of a numeric() money input to its amount rule', function () {
    $rules = MoneyInput::make('title')->numeric()->minValue(0)->maxValue(100)->getValidationRules();

    expect($rules)->not->toContain('numeric')
        ->and($rules)->not->toContain('max:100');
});

it('leaves an empty rich editor to required()', function (mixed $empty) {
    $failed = false;
    (new CharacterLength(min: 3, richText: true))
        ->validate('note', $empty, function () use (&$failed) {
            $failed = true;
        });

    expect($failed)->toBeFalse();

    SllFormHost::$schema = fn (): array => [RichEditor::make('note')->minLength(3)];

    Livewire::test(SllFormHost::class)
        ->set('data.note', $empty)
        ->call('check')
        ->assertHasNoErrors();
})->with(['null' => [null], 'empty string' => ['']]);
