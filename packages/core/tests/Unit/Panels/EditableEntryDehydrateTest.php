<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Contracts\DehydratesState;
use NyonCode\WireCore\Panels\Components\CheckboxEntry;
use NyonCode\WireCore\Panels\Components\TextInputEntry;
use NyonCode\WireCore\Panels\Components\ToggleEntry;

it('dehydrates a panel entry through the shared DehydratesState seam', function () {
    expect(ToggleEntry::make('a'))->toBeInstanceOf(DehydratesState::class)
        ->and(ToggleEntry::make('a')->dehydrateState('1'))->toBeTrue()
        ->and(CheckboxEntry::make('a')->dehydrateState(0))->toBeFalse()
        ->and(TextInputEntry::make('a')->dehydrateState('kept'))->toBe('kept');
});

it('keeps formatForSave() as a deprecated alias', function () {
    expect(expectDeprecation(fn () => ToggleEntry::make('a')->formatForSave('1'), 'EditableEntry::formatForSave', 'EditableEntry::dehydrateState'))->toBeTrue();
});

it('still asks an entry class that overrides formatForSave()', function () {
    $entry = new class('a') extends TextInputEntry
    {
        public function formatForSave(mixed $value): mixed
        {
            return strtoupper((string) $value);
        }
    };

    expect(expectDeprecation(fn () => $entry->dehydrateState('shout'), 'EditableEntry::formatForSave', 'EditableEntry::dehydrateState'))->toBe('SHOUT');
});

it('takes its validation rules as a Closure', function () {
    expect(TextInputEntry::make('a')->rules(fn () => ['required', 'max:3'])->getEditableRules())->toBe(['required', 'max:3'])
        ->and(TextInputEntry::make('a')->rules(['min:1'])->getEditableRules())->toBe(['min:1']);
});
