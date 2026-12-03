<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Attributes\ServerOnly;
use NyonCode\WireCore\Foundation\Support\ServerOnlyCallGuard;

trait SogTraitMethods
{
    public bool $traitRan = false;

    #[ServerOnly]
    public function fromTrait(): void
    {
        $this->traitRan = true;
    }
}

class SogHost extends Component
{
    use SogTraitMethods;

    public bool $ran = false;

    public bool $openRan = false;

    #[ServerOnly]
    public function internal(): string
    {
        $this->ran = true;

        return 'secret';
    }

    public function open(): void
    {
        $this->openRan = true;
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

class SogOverridingHost extends SogHost
{
    // Redefines a marked method without repeating the attribute.
    public function internal(): string
    {
        return 'overridden';
    }
}

class SogTraitOverridingHost extends Component
{
    use SogTraitMethods {
        fromTrait as protected traitVersion;
    }

    public bool $classRan = false;

    // The class's own method replaces the marked trait method.
    public function fromTrait(): void
    {
        $this->classRan = true;
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

it('keeps refusing a marked method that a subclass overrides', function () {
    expect(fn () => Livewire::test(SogOverridingHost::class)->call('internal'))
        ->toThrow(MethodNotFoundException::class);
});

it('keeps refusing a marked trait method that the class replaces', function () {
    expect(fn () => Livewire::test(SogTraitOverridingHost::class)->call('fromTrait'))
        ->toThrow(MethodNotFoundException::class);
});

it('refuses a wire call to a #[ServerOnly] method as if it did not exist', function () {
    expect(fn () => Livewire::test(SogHost::class)->call('internal'))
        ->toThrow(MethodNotFoundException::class);
});

it('refuses a #[ServerOnly] method that a trait contributes', function () {
    expect(fn () => Livewire::test(SogHost::class)->call('fromTrait'))
        ->toThrow(MethodNotFoundException::class);
});

it('leaves unmarked public methods callable', function () {
    Livewire::test(SogHost::class)->call('open')->assertSet('openRan', true);
});

it('keeps the marked method callable from PHP', function () {
    $host = new SogHost;

    expect($host->internal())->toBe('secret')
        ->and(ServerOnlyCallGuard::isServerOnly($host, 'internal'))->toBeTrue()
        ->and(ServerOnlyCallGuard::isServerOnly($host, 'open'))->toBeFalse()
        ->and(ServerOnlyCallGuard::isServerOnly($host, 'missing'))->toBeFalse();
});
