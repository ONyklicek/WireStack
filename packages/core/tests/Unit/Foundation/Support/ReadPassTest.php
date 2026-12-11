<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use NyonCode\WireCore\Foundation\Components\Component;
use NyonCode\WireCore\Foundation\Support\NameLabel;
use NyonCode\WireCore\Foundation\Support\ReadPass;

/*
 * A read pass keeps a component's answers for one render or one validation,
 * and for nothing longer: outside a pass every read is live, and a pass that
 * ends — by returning or by throwing — takes what it kept with it.
 */

function readPassComponent(string $name = 'city'): Component
{
    return new class($name) extends Component
    {
        protected function viewName(): string
        {
            return 'none';
        }
    };
}

it('is open only while its callback runs, and joins a pass already open', function () {
    expect(ReadPass::current())->toBeNull();

    $outer = null;
    $inner = null;

    ReadPass::run(function () use (&$outer, &$inner): void {
        $outer = ReadPass::current();
        ReadPass::run(function () use (&$inner): void {
            $inner = ReadPass::current();
        });
    });

    expect($outer)->toBeInt()
        ->and($inner)->toBe($outer)
        ->and(ReadPass::current())->toBeNull();
});

it('closes when its callback throws', function () {
    expect(fn () => ReadPass::run(fn () => throw new RuntimeException('boom')))
        ->toThrow(RuntimeException::class, 'boom');

    expect(ReadPass::current())->toBeNull();
});

it('hands back what the callback returns', function () {
    expect(ReadPass::run(fn () => 'drawn'))->toBe('drawn');
});

it('reads a closure label afresh on every call outside a pass', function () {
    $calls = 0;
    $field = readPassComponent()->label(function () use (&$calls): string {
        return 'City '.++$calls;
    });

    expect($field->getLabel())->toBe('City 1')
        ->and($field->getLabel())->toBe('City 2');
});

it('reads a closure label once per pass, and again in the next pass', function () {
    $calls = 0;
    $field = readPassComponent()->label(function () use (&$calls): string {
        return 'City '.++$calls;
    });

    $first = ReadPass::run(fn () => [$field->getLabel(), $field->getLabel(), $field->hasVisibleLabel()]);
    $second = ReadPass::run(fn () => $field->getLabel());

    expect($first)->toBe(['City 1', 'City 1', true])
        ->and($second)->toBe('City 2')
        ->and($calls)->toBe(2);
});

it('answers again once the label is set again within the pass', function () {
    $field = readPassComponent()->label('Before');

    $labels = ReadPass::run(function () use ($field): array {
        $before = $field->getLabel();
        $field->label('After');

        return [$before, $field->getLabel()];
    });

    expect($labels)->toBe(['Before', 'After']);
});

it('keeps answers apart for components on different state paths', function () {
    $template = readPassComponent()->label(fn ($component): string => 'At '.$component->getStatePath());

    $labels = ReadPass::run(function () use ($template): array {
        $first = (clone $template)->statePath('data.lines.0');
        $second = (clone $template)->statePath('data.lines.1');

        return [$template->getLabel(), $first->getLabel(), $second->getLabel()];
    });

    expect($labels)->toBe(['At city', 'At data.lines.0.city', 'At data.lines.1.city']);
});

it('does not draw an empty or hidden label, and asks for the label once to say so', function () {
    $calls = 0;
    $empty = readPassComponent()->label(function () use (&$calls): string {
        $calls++;

        return '';
    });

    expect($empty->hasVisibleLabel())->toBeFalse()
        ->and($calls)->toBe(1)
        ->and(readPassComponent()->hiddenLabel()->hasVisibleLabel())->toBeFalse()
        ->and(readPassComponent()->hasVisibleLabel())->toBeTrue();
});

it('still reads the label style on every call', function () {
    config()->set('wire-core.labels.from_name', 'headline');
    $headline = NameLabel::for('plan_period');

    config()->set('wire-core.labels.from_name', 'sentence');
    $sentence = NameLabel::for('plan_period');

    config()->set('wire-core.labels.from_name', 'headline');

    expect($headline)->toBe('Plan Period')
        ->and($sentence)->toBe('Plan period')
        ->and(NameLabel::for('plan_period'))->toBe('Plan Period');
});

it('starts its store of worked-out labels over once it is full', function () {
    config()->set('wire-core.labels.from_name', 'headline');

    for ($i = 0; $i < 4100; $i++) {
        expect(NameLabel::for('field_'.$i))->toBe(Str::headline('field_'.$i));
    }

    expect(NameLabel::for('field_0'))->toBe(Str::headline('field_0'));
});

it('forgets a kept closure label when the label is set again inside the pass', function () {
    $field = readPassComponent()->label(fn (): string => 'Before');

    $seen = ReadPass::run(function () use ($field): array {
        $first = $field->getLabel();
        $field->label(fn (): string => 'After');

        return [$first, $field->getLabel()];
    });

    expect($seen)->toBe(['Before', 'After']);
});
