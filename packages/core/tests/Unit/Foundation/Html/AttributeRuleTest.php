<?php

declare(strict_types=1);

use NyonCode\WireCore\Exceptions\HtmlPolicyException;
use NyonCode\WireCore\Foundation\Contracts\WireException;
use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;

/*
 * One attribute's rule, the same on an HTML element and on a TipTap JSON node.
 * A value it rejects comes back as null; what it keeps may be normalised.
 */

function applyRule(AttributeRule $rule, mixed $value): mixed
{
    return $rule->apply($value, HtmlPolicy::richContent());
}

it('keeps a value matching a pattern as it was', function () {
    $rule = AttributeRule::pattern('/^[0-9A-Z]{26}$/');

    expect(applyRule($rule, '01HZY3K4M5N6P7Q8R9S0T1V2W3'))->toBe('01HZY3K4M5N6P7Q8R9S0T1V2W3')
        ->and(applyRule($rule, '01hzy3k4m5n6p7q8r9s0t1v2w3'))->toBeNull()
        ->and(applyRule($rule, ['01HZY3K4M5N6P7Q8R9S0T1V2W3']))->toBeNull()
        ->and(applyRule(AttributeRule::pattern('/^\d+$/'), 42))->toBe(42);
});

it('keeps one of the listed values, in the listed type', function () {
    $rule = AttributeRule::oneOf([1, 2, 3]);

    expect(applyRule($rule, 2))->toBe(2)
        ->and(applyRule($rule, '2'))->toBe(2)
        ->and(applyRule($rule, 4))->toBeNull()
        ->and(applyRule($rule, true))->toBeNull()
        ->and(applyRule(AttributeRule::oneOf([true, 'x']), true))->toBeTrue()
        ->and(applyRule(AttributeRule::oneOf([true, 'x']), '1'))->toBeNull();
});

it('holds a url to the policy link schemes and a media url to its media schemes', function () {
    expect(applyRule(AttributeRule::url(), 'https://example.cz/a'))->toBe('https://example.cz/a')
        ->and(applyRule(AttributeRule::url(), 'mailto:a@b.cz'))->toBe('mailto:a@b.cz')
        ->and(applyRule(AttributeRule::url(), 'javascript:alert(1)'))->toBeNull()
        ->and(applyRule(AttributeRule::url(), " java\tscript:alert(1)"))->toBeNull()
        ->and(applyRule(AttributeRule::mediaUrl(), '/media/1.png'))->toBe('/media/1.png')
        ->and(applyRule(AttributeRule::mediaUrl(), 'mailto:a@b.cz'))->toBeNull()
        ->and(applyRule(AttributeRule::mediaUrl(), 'data:image/svg+xml,<svg onload=alert(1)>'))->toBeNull();
});

it('asks a closure, and keeps the value as it was when it says yes', function () {
    $rule = AttributeRule::using(fn (mixed $value): bool => is_array($value) && count($value) <= 2);

    expect(applyRule($rule, ['a', 'b']))->toBe(['a', 'b'])
        ->and(applyRule($rule, ['a', 'b', 'c']))->toBeNull()
        ->and(applyRule(AttributeRule::using(fn (): string => 'yes'), 'x'))->toBeNull();
});

it('reads strings, integers, integer lists, classes and fixed values', function () {
    expect(applyRule(AttributeRule::string(), 12))->toBe('12')
        ->and(applyRule(AttributeRule::string(), ['x']))->toBeNull()
        ->and(applyRule(AttributeRule::integer(), '7'))->toBe(7)
        ->and(applyRule(AttributeRule::integer(), 'seven'))->toBeNull()
        ->and(applyRule(AttributeRule::integer(1, 3), 4))->toBeNull()
        ->and(applyRule(AttributeRule::integer(1, 3), 0))->toBeNull()
        ->and(applyRule(AttributeRule::integer(1, 3), 3))->toBe(3)
        ->and(applyRule(AttributeRule::integerList(), [120, null]))->toBe([120, null])
        ->and(applyRule(AttributeRule::integerList(), ['120']))->toBeNull()
        ->and(applyRule(AttributeRule::integerList(), ['a' => 1]))->toBeNull()
        ->and(applyRule(AttributeRule::classes(), 'underline fixed inset-0'))->toBe('underline')
        ->and(applyRule(AttributeRule::fixed('noopener'), 'opener'))->toBe('noopener')
        ->and(AttributeRule::fixed('noopener')->fixedValue())->toBe('noopener')
        ->and(AttributeRule::string()->fixedValue())->toBeNull();
});

it('gives an HTML attribute only a string', function () {
    $policy = HtmlPolicy::richContent();

    expect(AttributeRule::oneOf([1, 2])->applyToHtml('2', $policy))->toBe('2')
        ->and(AttributeRule::url()->applyToHtml('javascript:x', $policy))->toBeNull()
        ->and(AttributeRule::using(fn () => true)->applyToHtml('x', $policy))->toBe('x');
});

it('takes the short forms: a regex, a list, a closure', function () {
    expect(applyRule(AttributeRule::from('/^a$/'), 'a'))->toBe('a')
        ->and(applyRule(AttributeRule::from(['x', 'y']), 'y'))->toBe('y')
        ->and(applyRule(AttributeRule::from(fn ($v) => $v === 'z'), 'z'))->toBe('z')
        ->and(AttributeRule::from($rule = AttributeRule::url()))->toBe($rule);
});

it('marks a rule required on a copy', function () {
    $rule = AttributeRule::url();

    expect($rule->required()->isRequired())->toBeTrue()
        ->and($rule->isRequired())->toBeFalse()
        ->and($rule->required()->required(false)->isRequired())->toBeFalse();
});

it('refuses, at declaration, a rule that could never be applied', function (Closure $declare) {
    expect($declare)->toThrow(HtmlPolicyException::class);

    try {
        $declare();
    } catch (HtmlPolicyException $e) {
        expect($e)->toBeInstanceOf(WireException::class)->toBeInstanceOf(InvalidArgumentException::class);
    }
})->with([
    'not a regex' => [fn () => AttributeRule::pattern('url')],
    'shorthand that is not a regex' => [fn () => AttributeRule::from('[0-9]+')],
    'empty choices' => [fn () => AttributeRule::oneOf([])],
    'keyed choices' => [fn () => AttributeRule::oneOf(['a' => 'b'])],
    'non-scalar choice' => [fn () => AttributeRule::oneOf([['x']])],
    'not a rule' => [fn () => AttributeRule::from(42, 'documentId')],
]);

it('keys a rule by what it allows, and a closure by its identity', function () {
    $check = fn () => true;

    expect(AttributeRule::pattern('/a/')->key())->toBe(AttributeRule::pattern('/a/')->key())
        ->and(AttributeRule::pattern('/a/')->key())->not->toBe(AttributeRule::pattern('/b/')->key())
        ->and(AttributeRule::url()->required()->key())->not->toBe(AttributeRule::url()->key())
        ->and(AttributeRule::using($check)->key())->toBe(AttributeRule::using($check)->key())
        ->and(AttributeRule::using($check)->key())->not->toBe(AttributeRule::using(fn () => true)->key());
});
