<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\BaseAction;

/*
 * An action is Htmlable, so echoing it is a promise to draw it. `toHtml()` used
 * to return an empty string, and `{{ $action }}` — or an action handed to any
 * slot that takes an Htmlable, such as an empty state's button row — rendered
 * nothing at all while `->render()` drew the button.
 */

it('renders the same button from toHtml() as from render()', function () {
    $action = Action::make('invite')->label('Invite a teammate');

    expect($action->toHtml())->not->toBe('')
        ->toBe($action->render())
        ->toContain('Invite a teammate')
        ->toContain('wire:click="mountAction(&#039;invite&#039;)"');
});

it('draws an action echoed in Blade', function () {
    $action = Action::make('invite')->label('Invite a teammate');

    expect(Blade::render('<div>{{ $action }}</div>', ['action' => $action]))
        ->toBe('<div>'.$action->render().'</div>');
});

it('renders nothing for an action the user may not run', function () {
    expect(Action::make('invite')->hidden()->toHtml())->toBe('');
});

it('renders the same group from toHtml() as from render()', function () {
    $group = ActionGroup::make([
        Action::make('edit')->label('Edit'),
        Action::make('archive')->label('Archive'),
    ]);

    expect($group->toHtml())->not->toBe('')
        ->toBe($group->render())
        ->toContain('Archive');
});

test('a subclass of its own that never declared render() still loads and draws nothing', function () {
    $action = new class('legacy') extends BaseAction {};

    expect(method_exists($action, 'render'))->toBeFalse()
        ->and($action->toHtml())->toBe('');
});

/*
 * BaseAction declares no render() of its own, so a subclass an application
 * wrote with a render() of a different shape — no return type, a required
 * argument — still loads. Declared on the base, either one would be a fatal
 * "must be compatible" error the moment the class is loaded.
 */
test('a subclass whose own render() has no return type still loads and is echoed', function () {
    $action = new class('legacy') extends BaseAction
    {
        public function render()
        {
            return '<button>legacy</button>';
        }
    };

    expect($action->toHtml())->toBe('<button>legacy</button>');
});

test('a subclass whose own render() needs an argument still loads and draws nothing when echoed', function () {
    $action = new class('legacy') extends BaseAction
    {
        public function render(string $context): string
        {
            return "<button>{$context}</button>";
        }
    };

    expect($action->toHtml())->toBe('')
        ->and($action->render('toolbar'))->toBe('<button>toolbar</button>');
});
