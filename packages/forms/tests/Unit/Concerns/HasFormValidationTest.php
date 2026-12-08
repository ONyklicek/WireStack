<?php

declare(strict_types=1);

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Livewire\Component;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;

/**
 * Host whose `data` bag backs a field bound under the `data` statePath, so the
 * reactive `$get` accessor resolves sibling values in conditioning closures.
 */
class HasFormValidationHost extends Component
{
    /** @var array<string, mixed> */
    public array $data = [
        'type' => 'business',
        'company' => 'ACME',
    ];

    public function render(): string
    {
        return '<div></div>';
    }
}

test('rules() accepts a Closure returning an array of rules', function () {
    $field = TextInput::make('name')->rules(fn (): array => ['string', 'max:10']);

    expect($field->getValidationRules())->toBe(['string', 'max:10']);
});

test('rules() accepts a Closure returning a single string rule', function () {
    $field = TextInput::make('name')->rules(fn (): string => 'email');

    expect($field->getValidationRules())->toBe(['email']);
});

test('rules() flattens Closure entries inside a rules array', function () {
    $field = TextInput::make('name')->rules([
        'string',
        fn (): array => ['max:10', 'min:2'],
        fn (): string => 'alpha',
    ]);

    expect($field->getValidationRules())->toBe(['string', 'max:10', 'min:2', 'alpha']);
});

test('rules() keeps a Laravel closure rule (one taking $fail) as the rule itself', function () {
    $rule = function (string $attribute, mixed $value, Closure $fail): void {
        if ($value !== 'ok') {
            $fail('Not ok.');
        }
    };
    $field = TextInput::make('name')->rules(['string', $rule]);

    $rules = $field->getValidationRules();

    expect($rules)->toBe(['string', $rule])
        ->and(validator(['name' => 'ok'], ['name' => $rules])->passes())->toBeTrue()
        ->and(validator(['name' => 'nope'], ['name' => $rules])->errors()->first('name'))->toBe('Not ok.');
});

test('a rule factory may still return a Laravel closure rule', function () {
    $field = TextInput::make('name')->rules([fn () => function (string $attribute, mixed $value, Closure $fail): void {
        $fail('Never.');
    }]);

    expect(validator(['name' => 'x'], ['name' => $field->getValidationRules()])->errors()->first('name'))->toBe('Never.');
});

test('rules() keeps a Laravel closure rule whose third parameter is not named $fail', function () {
    $rule = function ($attribute, $value, $reject): void {
        if ($value !== 'ok') {
            $reject('Not ok.');
        }
    };
    $typed = function (string $attribute, mixed $value, Closure $reject): void {
        $reject('Never.');
    };
    $field = TextInput::make('name')->rules([$rule, $typed]);

    $rules = $field->getValidationRules();

    expect($rules)->toBe([$rule, $typed])
        ->and(validator(['name' => 'nope'], ['name' => [$rule]])->errors()->first('name'))->toBe('Not ok.')
        ->and(validator(['name' => 'x'], ['name' => [$typed]])->errors()->first('name'))->toBe('Never.');
});

test('rules() keeps a Laravel closure rule whose failure callback is optional', function () {
    // Laravel passes the callback even when it may be left out, and a factory
    // could never be handed the required $attribute and $value.
    $rule = function ($attribute, $value, $reject = null): void {
        if ($value !== 'ok') {
            $reject('Not ok.');
        }
    };
    $field = TextInput::make('name')->rules([$rule]);

    expect($field->getValidationRules())->toBe([$rule])
        ->and(validator(['name' => 'nope'], ['name' => [$rule]])->errors()->first('name'))->toBe('Not ok.');
});

test('a closure the evaluator can resolve stays a rule factory', function () {
    $host = new HasFormValidationHost;
    $field = TextInput::make('company')
        ->statePath('data')
        ->livewire($host)
        ->rules([
            fn ($get): string => $get('type') === 'business' ? 'required' : 'nullable',
            fn (callable $get, $set, $state): string => $state === 'ACME' ? 'string' : 'integer',
            fn ($component, $get, $state = null): string => $component instanceof TextInput ? 'max:10' : 'min:1',
        ]);

    expect($field->getValidationRules())->toBe(['required', 'string', 'max:10']);
});

test('rules() Closure can read live sibling state via $get', function () {
    $field = TextInput::make('company')
        ->statePath('data')
        ->livewire(new HasFormValidationHost)
        ->rules(fn (callable $get): array => $get('type') === 'business' ? ['required'] : ['nullable']);

    expect($field->getValidationRules())->toBe(['required']);
});

test('requiredIf makes the field required only when the sibling matches', function () {
    $required = TextInput::make('company')
        ->statePath('data')
        ->livewire(new HasFormValidationHost)
        ->requiredIf('type', 'business');

    $optional = TextInput::make('company')
        ->statePath('data')
        ->livewire(new HasFormValidationHost)
        ->requiredIf('type', 'individual');

    expect($required->isRequired())->toBeTrue()
        ->and($optional->isRequired())->toBeFalse();
});

test('requiredIf accepts a set of accepted values', function () {
    $field = TextInput::make('company')
        ->statePath('data')
        ->livewire(new HasFormValidationHost)
        ->requiredIf('type', ['business', 'nonprofit']);

    expect($field->isRequired())->toBeTrue();
});

test('requiredIf matches a select value the browser sent back as a string', function () {
    // A record loads a foreign key as 5; once the user picks the same option
    // again the browser sends "5". The condition must not flip between them.
    $host = new HasFormValidationHost;
    $host->data['category_id'] = '5';

    $field = TextInput::make('reason')
        ->statePath('data')
        ->livewire($host)
        ->requiredIf('category_id', 5);

    $unless = TextInput::make('reason')
        ->statePath('data')
        ->livewire($host)
        ->requiredUnless('category_id', 5);

    expect($field->isRequired())->toBeTrue()
        ->and($unless->isRequired())->toBeFalse();
});

test('requiredUnless inverts the match', function () {
    $required = TextInput::make('company')
        ->statePath('data')
        ->livewire(new HasFormValidationHost)
        ->requiredUnless('type', 'individual');

    $optional = TextInput::make('company')
        ->statePath('data')
        ->livewire(new HasFormValidationHost)
        ->requiredUnless('type', 'business');

    expect($required->isRequired())->toBeTrue()
        ->and($optional->isRequired())->toBeFalse();
});

test('requiredWith requires the field when the sibling is filled', function () {
    $host = new HasFormValidationHost;

    $required = TextInput::make('name')
        ->statePath('data')
        ->livewire($host)
        ->requiredWith('company');

    expect($required->isRequired())->toBeTrue();

    $host->data['company'] = '';

    expect($required->isRequired())->toBeFalse();
});

test('resolved rules preserve a Rule object and skip the implicit option constraint', function () {
    $field = Select::make('role')
        ->options(['a' => 'A', 'b' => 'B'])
        ->rules([Rule::in(['a', 'b'])]);

    $rules = $field->getValidationRules();

    expect($rules)->toHaveCount(1)
        ->and($rules[0])->toBeInstanceOf(In::class);
});

test('validatesLive is false by default', function () {
    expect(TextInput::make('name')->validatesLive())->toBeFalse();
});

test('validateLive marks the field and enables live binding', function () {
    $field = TextInput::make('name')->validateLive();

    expect($field->validatesLive())->toBeTrue()
        ->and($field->isLive())->toBeTrue();
});

test('validateOnBlur marks the field and enables blur binding', function () {
    $field = TextInput::make('name')->validateOnBlur();

    expect($field->validatesLive())->toBeTrue()
        ->and($field->isLiveOnBlur())->toBeTrue();
});

test('validateLive(false) leaves the field opted out', function () {
    expect(TextInput::make('name')->validateLive(false)->validatesLive())->toBeFalse();
});

test('validateOnBlur(false) leaves the field opted out', function () {
    expect(TextInput::make('name')->validateOnBlur(false)->validatesLive())->toBeFalse();
});
