<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireCore\Actions\ActionHalt;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireCore\Actions\ModalFooterAction;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Concerns\HasEmptyStateHeading;
use NyonCode\WireCore\Foundation\Enums\Size;
use NyonCode\WireCore\Foundation\Icons\Icon;
use NyonCode\WireCore\Foundation\Schema\Callout;
use NyonCode\WireCore\Foundation\Schema\EmptyState;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireCore\Foundation\Schema\Step;
use NyonCode\WireCore\Foundation\Schema\Tab;
use NyonCode\WireCore\Foundation\Support\EvaluatesClosures;
use NyonCode\WireCore\Modals\ConfirmationDialog;
use NyonCode\WireCore\Modals\Modal;
use NyonCode\WireCore\Notifications\NotificationAction;
use NyonCode\WireCore\Widgets\ChartItem;
use NyonCode\WireCore\Widgets\ListItem;
use NyonCode\WireCore\Widgets\ProgressItem;
use NyonCode\WireCore\Widgets\Stat;
use NyonCode\WireCore\Widgets\Widget;

function closureColorRecord(array $attributes = []): Model
{
    $record = new class extends Model
    {
        protected $guarded = [];
    };

    return $record->forceFill($attributes);
}

// ─── The canonical colour slot ───────────────────────────────────────────

it('resolves a colour Closure on every widget item', function () {
    expect(Stat::make('Revenue', '10')->color(fn () => 'success')->getValueColorClass())
        ->toBe(Stat::make('Revenue', '10')->color('success')->getValueColorClass())
        ->and(ListItem::make('Paid')->color(fn () => Color::Danger)->getColor())->toBe('danger')
        ->and(ProgressItem::make('Disk')->color(fn () => null)->getColor())->toBeNull()
        ->and(ChartItem::make('Q1')->color(fn () => 'warning')->getColor())->toBe('warning')
        ->and(ChartItem::make('Q2')->getColor())->toBe('primary');
});

it('keeps a literal colour exactly as given', function () {
    expect(Stat::make('a', 'b')->color('#abc')->getColor())->toBe('#abc')
        ->and(Stat::make('a', 'b')->color(Color::Info)->getColor())->toBe('info');
});

it('resolves a colour Closure on a modal footer action and a halt', function () {
    expect(ModalFooterAction::make('save')->color(fn () => Color::Success)->getColor())->toBe('success')
        ->and(ModalFooterAction::make('save')->getColor())->toBe('gray')
        ->and(ActionHalt::make()->color(fn () => 'danger')->getColor())->toBe('danger');
});

// ─── Modal icons ─────────────────────────────────────────────────────────

it('resolves a modal icon and its colour from Closures', function () {
    $modal = Modal::make()->icon(fn () => Icon::trash, fn () => Color::Danger)->color(fn () => 'danger');

    expect($modal->getIcon())->toBe(Icon::trash->value())
        ->and($modal->getIconColor())->toBe('danger')
        ->and($modal->getColor())->toBe('danger')
        ->and(Modal::make()->icon('info')->getIconColor())->toBe('gray');
});

it('keeps the confirmation dialog warning default and a chosen icon colour', function () {
    expect(ConfirmationDialog::make()->icon('trash')->getIconColor())->toBe('warning')
        ->and(ConfirmationDialog::make()->icon('trash', Color::Danger)->icon('x')->getIconColor())->toBe('danger')
        ->and(ConfirmationDialog::make()->icon(fn () => 'trash')->getIcon())->toBe('trash')
        ->and(ConfirmationDialog::make()->color(fn () => Color::Info)->toArray()['color'])->toBe('info');
});

// ─── Schema and widget icons through HasIcon ─────────────────────────────

it('takes an icon Closure on every schema layout and widget item', function (object $component) {
    expect($component->icon(fn () => Icon::check)->getIcon())->toBe(Icon::check->value())
        ->and($component->icon('outline:eye')->getIcon())->toBe('outline:eye')
        ->and($component->icon(null)->getIcon())->toBeNull();
})->with([
    'section' => fn () => Section::make('Details'),
    'step' => fn () => Step::make('One'),
    'tab' => fn () => Tab::make('General'),
    'empty state' => fn () => EmptyState::make(),
    'callout' => fn () => Callout::make(),
    'stat' => fn () => Stat::make('a', 'b'),
    'list item' => fn () => ListItem::make('a'),
    'progress item' => fn () => ProgressItem::make('a'),
    'chart item' => fn () => ChartItem::make('a'),
]);

// ─── Callout ─────────────────────────────────────────────────────────────

it('resolves the callout colour and heading from Closures', function () {
    $callout = Callout::make()->color(fn () => Color::Danger)->title(fn () => 'Careful');

    expect($callout->getColor())->toBe('danger')
        ->and($callout->getColorClasses())->toBe(Callout::make()->danger()->getColorClasses())
        ->and($callout->getHeading())->toBe('Careful')
        ->and(Callout::make()->getColor())->toBe('info')
        ->and(Callout::make()->dismissible()->isDismissible())->toBeTrue();
});

// ─── Notification action ─────────────────────────────────────────────────

it('takes a Color enum on a notification action', function () {
    expect(NotificationAction::make('Open', 'open')->color(Color::Success)->toArray()['color'])->toBe('success')
        ->and(NotificationAction::make('Open', 'open')->color('danger')->toArray()['color'])->toBe('danger');
});

// ─── Action group ────────────────────────────────────────────────────────

it('resolves the action group trigger from Closures given the row', function () {
    $group = ActionGroup::make([Action::make('edit'), Action::make('view')])
        ->label(fn ($record) => $record?->name)
        ->icon(fn ($record) => $record ? Icon::pencil : null)
        ->tooltip(fn ($record) => 'Row '.$record?->id)
        ->size(fn () => Size::Lg)
        ->color(fn ($record) => $record ? Color::Danger : null);

    $row = closureColorRecord(['id' => 7, 'name' => 'Seven']);

    expect($group->getLabel($row))->toBe('Seven')
        ->and($group->getIcon($row))->toBe(Icon::pencil->value())
        ->and($group->getTooltip($row))->toBe('Row 7')
        ->and($group->getSize($row))->toBe('lg')
        ->and($group->getColor($row))->toBe('danger')
        ->and($group->getLabel())->toBeNull()
        ->and($group->getIcon())->toBeNull()
        ->and($group->getColor())->toBe('gray')
        ->and($group->getTriggerClasses($row))->toContain('px-4')
        ->and((string) $group->getTriggerIconHtml())->toBe('')
        ->and((string) $group->getTriggerIconHtml($row))->toContain('<svg');
});

it('keeps the action group defaults for literal values', function () {
    $group = ActionGroup::make([Action::make('edit')]);

    expect($group->getIcon())->toBe('dots-vertical')
        ->and($group->getSize())->toBe('sm')
        ->and($group->size(Size::Xs)->getSize())->toBe('xs');
});

it('hides an action group, on its own or per row', function () {
    $actions = [Action::make('edit'), Action::make('view')];
    $row = closureColorRecord(['id' => 1, 'locked' => true]);

    expect(ActionGroup::make($actions)->hidden()->render($row))->toBe('')
        ->and(ActionGroup::make($actions)->visible(false)->render())->toBe('')
        ->and(ActionGroup::make($actions)->hidden(fn ($record) => $record->locked)->render($row))->toBe('')
        ->and(ActionGroup::make($actions)->visible(fn ($record) => ! $record->locked)->isHidden($row))->toBeTrue()
        ->and(ActionGroup::make($actions)->render($row))->not->toBe('');
});

it('drops a hidden nested group from its parent', function () {
    $nested = ActionGroup::make([Action::make('archive')])->hidden();
    $parent = ActionGroup::make([Action::make('edit'), $nested]);

    expect($parent->getVisibleActions())->toHaveCount(1)
        ->and(ActionGroup::make([Action::make('edit'), ActionGroup::make([Action::make('x')])])->getVisibleActions())->toHaveCount(2);
});

it('hides and refuses every action in a hidden group, at any depth', function () {
    $row = closureColorRecord(['id' => 1, 'locked' => true]);
    $open = closureColorRecord(['id' => 2, 'locked' => false]);

    $deep = Action::make('deep');
    $inner = ActionGroup::make([$deep]);
    $child = Action::make('child');
    $header = HeaderAction::make('export');

    ActionGroup::make([$child, $inner, $header])->hidden(fn ($record) => $record?->locked === true);

    expect($child->isHidden($row))->toBeTrue()
        ->and($child->canExecute($row))->toBeFalse()
        ->and($deep->canExecute($row))->toBeFalse()
        ->and($inner->isHidden($row))->toBeTrue()
        ->and($child->canExecute($open))->toBeTrue()
        ->and($deep->canExecute($open))->toBeTrue()
        ->and($child->getParentGroup())->not->toBeNull();

    $loneHeader = HeaderAction::make('import');
    ActionGroup::make([$loneHeader])->hidden();

    expect($loneHeader->canExecute())->toBeFalse()
        // A record-aware rule asked without a record falls back to visible.
        ->and($header->canExecute())->toBeTrue();
});

it('takes a Closure for a widget heading and description', function () {
    $widget = new class extends Widget
    {
        protected function viewName(): string
        {
            return 'none';
        }
    };
    $widget->heading(fn () => 'Revenue')->description(fn () => 'This month');

    expect($widget->getHeading())->toBe('Revenue')
        ->and($widget->getDescription())->toBe('This month')
        ->and($widget->heading('Plain')->getHeading())->toBe('Plain')
        ->and($widget->description(null)->getDescription())->toBeNull();
});

it('has no empty-state heading until a surface supplies a default or one is set', function () {
    $surface = new class
    {
        use EvaluatesClosures;
        use HasEmptyStateHeading;
    };

    expect($surface->getEmptyStateHeading())->toBeNull()
        ->and($surface->emptyStateHeading('Nothing here')->getEmptyStateHeading())->toBe('Nothing here');
});
