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

    expect($action->render())->toBe('')
        ->and($action->toHtml())->toBe('');
});
