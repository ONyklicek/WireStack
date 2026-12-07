<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Core\Support\Deprecation;
use NyonCode\WireForms\Components\BelongsToSelect;
use NyonCode\WireForms\Components\CheckboxList;
use NyonCode\WireForms\Components\MorphToSelect\Type;
use NyonCode\WireForms\Components\Radio;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Tags;
use NyonCode\WireForms\Support\OptionKey;

/*
 * The choice fields share one vocabulary: the same method names the same
 * thing on every field that has it, and an older name keeps working as an
 * alias that says it is deprecated.
 */

/**
 * Run `$call` and return the deprecation messages it raised.
 *
 * @return array<int, string>
 */
function choiceDeprecations(Closure $call): array
{
    Deprecation::reset();
    $messages = [];

    set_error_handler(function (int $level, string $message) use (&$messages): bool {
        $messages[] = $message;

        return true;
    }, E_USER_DEPRECATED);

    try {
        $call();
    } finally {
        restore_error_handler();
        Deprecation::reset();
    }

    return $messages;
}

it('reduces every kind of option key to one string', function () {
    expect(OptionKey::of(true))->toBe('1')
        ->and(OptionKey::of(false))->toBe('0')
        ->and(OptionKey::of(7))->toBe('7')
        ->and(OptionKey::of(1.5))->toBe('1.5')
        ->and(OptionKey::of('a'))->toBe('a')
        ->and(OptionKey::of(['a']))->toBeNull()
        ->and(OptionKey::of(null))->toBeNull()
        ->and(OptionKey::set([1, 'a', null, [2]]))->toBe(['1' => true, 'a' => true]);
});

it('offers neither a list nor null as a single option', function () {
    $field = Select::make('status')->options(['a' => 'A']);

    expect($field->offersOption(['a']))->toBeFalse()
        ->and($field->offersOption(null))->toBeFalse()
        ->and($field->offersOption('a'))->toBeTrue();
});

it('gives Radio and Select one boolean() with optional labels and a condition', function (string $class) {
    $field = $class::make('active')->boolean(trueLabel: 'On', falseLabel: 'Off');

    expect($field->getOptions())->toBe([1 => 'On', 0 => 'Off'])
        ->and($class::make('active')->boolean()->getOptions())->toBe([1 => 'Yes', 0 => 'No'])
        ->and($class::make('active')->boolean(false)->getOptions())->toBe([]);
})->with([
    // Keyed: an unkeyed pair of class-strings reads as a [class, method]
    // callable to the Pest that runs with Laravel 12.
    'radio' => [Radio::class],
    'select' => [Select::class],
]);

it('falls back to English boolean labels without a translator', function () {
    $translator = app('translator');
    app()->forgetInstance('translator');
    app()->offsetUnset('translator');

    try {
        expect(Radio::make('active')->boolean()->getOptions())->toBe([1 => 'Yes', 0 => 'No']);
    } finally {
        app()->instance('translator', $translator);
    }
});

it('offers disabledOptions() on every option field, and descriptions() where rows have room', function () {
    foreach ([Select::make('a'), Radio::make('a'), CheckboxList::make('a')] as $field) {
        expect($field->disabledOptions(fn (): array => ['x'])->getDisabledOptionValues())->toBe(['x'])
            ->and($field->isOptionDisabled('x'))->toBeTrue()
            ->and($field->isOptionDisabled(['x']))->toBeFalse();
    }

    foreach ([Radio::make('a'), CheckboxList::make('a')] as $field) {
        expect($field->descriptions(['x' => 'Ex'])->getDescriptions())->toBe(['x' => 'Ex']);
    }
});

it('sets a relationship title with titleAttribute() everywhere', function () {
    expect(BelongsToSelect::make('company_id')->titleAttribute('name')->relationship('company')->getTitleAttribute())->toBe('name')
        ->and(Tags::make('tags')->relationship('tags', 'label')->getTitleAttribute())->toBe('label')
        ->and(Type::make(Model::class)->titleAttribute('title')->getTitleAttribute())->toBe('title');
});

it('keeps isPreload() as a deprecated alias of isPreloaded()', function () {
    $field = BelongsToSelect::make('company_id')->preload();
    $value = null;

    $messages = choiceDeprecations(function () use ($field, &$value): void {
        $value = $field->isPreload();
    });

    expect($value)->toBeTrue()
        ->and($messages)->toHaveCount(1)
        ->and($messages[0])->toContain('isPreloaded()');
});

it('warns that a plain Select ignores relationship(), and keeps the value', function () {
    $field = null;

    $messages = choiceDeprecations(function () use (&$field): void {
        $field = Select::make('company_id')->relationship('company', 'name');
    });

    expect($messages)->toHaveCount(1)
        ->and($messages[0])->toContain(BelongsToSelect::class.'::relationship()')
        ->and($field->getRelationship())->toBe('company')
        ->and(choiceDeprecations(fn () => BelongsToSelect::make('company_id')->relationship('company', 'name')))->toBe([]);
});

it('evaluates a BelongsToSelect create callback by name, and still takes a positional one', function () {
    $named = BelongsToSelect::make('company_id')->createOptionUsing(fn (array $data, ?string $missing = null): string => 'named-'.$data['name']);
    $empty = BelongsToSelect::make('company_id')->createOptionUsing(fn (): string => 'none');
    $positional = BelongsToSelect::make('company_id')->createOptionUsing(fn (array $attributes): string => 'positional-'.$attributes['name']);
    $result = null;

    expect($named->createOption(['name' => 'x']))->toBe('named-x')
        ->and($empty->createOption(['name' => 'x']))->toBe('none');

    $messages = choiceDeprecations(function () use ($positional, &$result): void {
        $result = $positional->createOption(['name' => 'x']);
    });

    expect($result)->toBe('positional-x')
        ->and($messages)->toHaveCount(1)
        ->and($messages[0])->toContain('$data');
});

it('labels a multiple select from its option list once, asking a label callback only when set', function () {
    $evaluations = 0;
    $field = Select::make('tags')->multiple()->options(function () use (&$evaluations): array {
        $evaluations++;

        return ['a' => 'A', 'b' => 'B'];
    });

    expect($field->getOptionLabels(['a', 'b', 'z']))->toBe(['a' => 'A', 'b' => 'B'])
        ->and($evaluations)->toBe(1)
        ->and(Select::make('tags')->multiple()->getOptionLabelUsing(fn ($value) => strtoupper((string) $value))->getOptionLabels(['a']))->toBe(['a' => 'A']);
});

it('counts the items of a multiple select and a tags field', function () {
    expect(Select::make('t')->multiple()->minItems(1)->maxItems(3)->implicitValidationRules())->toBe(['nullable', 'array', 'min:1', 'max:3'])
        ->and(Select::make('t')->multiple()->required()->implicitValidationRules())->toBe(['array'])
        ->and(Select::make('t')->multiple()->implicitValidationRules())->toBe(['nullable', 'array'])
        ->and(Tags::make('t')->maxItems(2)->implicitValidationRules())->toBe(['nullable', 'array', 'max:2'])
        ->and(Tags::make('t')->required()->implicitValidationRules())->toBe(['array'])
        ->and(Tags::make('t')->allowDuplicates()->itemValidationRules())->toBe(['string', 'max:'.Tags::MAX_TAG_LENGTH]);
});

it('offers a closed column tag only from its suggestions', function () {
    $field = Tags::make('t')->suggestions(['php'])->allowNew(false);

    expect($field->offersTag('php'))->toBeTrue()
        ->and($field->offersTag('go'))->toBeFalse();
});
