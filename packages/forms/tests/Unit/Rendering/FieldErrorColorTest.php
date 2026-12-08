<?php

declare(strict_types=1);

use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use NyonCode\WireForms\Components\DateTimePicker;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;

/*
 * A rejected field — its border, its ring, its message, and the asterisk of a
 * required one — is drawn in the `danger` role, so re-pointing that role in
 * `wire-core.colors` re-colours a form's errors with everything else.
 */

/** Render a field as if the server had rejected its value. */
function renderRejectedField(Field $field): string
{
    $errors = (new ViewErrorBag)->put('default', new MessageBag([$field->getStatePath() => ['Rejected.']]));

    view()->share('errors', $errors);
    view()->share('_instance', new class
    {
        public function getId(): string
        {
            return 'test-component';
        }
    });

    return $field->render()->render();
}

it('draws a rejected field in red by default', function () {
    $html = renderRejectedField(TextInput::make('email')->required());

    expect($html)->toContain('!border-red-500 focus:!border-red-500 focus:!ring-red-500')
        ->toContain('text-red-600 dark:text-red-400');
});

it('re-colours a rejected field when danger is re-pointed', function (Field $field, string $border) {
    config()->set('wire-core.colors.danger', 'rose');

    $html = renderRejectedField($field);

    expect($html)->toContain($border)
        // The message under it, and for a required field the asterisk.
        ->toContain('text-rose-600 dark:text-rose-400')
        ->not->toMatch('/(?<![\w-])(?:[\w-]+:)*(?:border|ring|text)-red-\d/');
})->with([
    'text input' => [fn () => TextInput::make('email')->required(), '!border-rose-500 focus:!border-rose-500 focus:!ring-rose-500'],
    'textarea' => [fn () => Textarea::make('notes')->required(), '!border-rose-500 focus:!border-rose-500 focus:!ring-rose-500'],
    'date picker' => [fn () => DateTimePicker::make('starts_at')->required(), '!border-rose-500 focus:!border-rose-500 focus:!ring-rose-500'],
    'native select' => [fn () => Select::make('plan')->options(['a' => 'A'])->native()->required(), '!border-rose-500'],
]);
