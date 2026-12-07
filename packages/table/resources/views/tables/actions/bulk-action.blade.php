@php

    use NyonCode\WireCore\Actions\BulkAction;

    assert($action instanceof BulkAction);

    // Base, size and colour from the action itself — the shared button scale and
    // palette — so a toolbar button matches every other button of that size.
    $classes = $action->getButtonClasses();
    $disabled = $action->isDisabled();
    if ($disabled) {
        $classes .= ' opacity-50 cursor-not-allowed';
    }
@endphp

<button
        type="button"
        @if($action->hasModal())
            wire:click="openBulkActionModal('{{ $action->getName() }}')"
        @else
            wire:click="executeBulkAction('{{ $action->getName() }}')"
        @endif
        class="{{ $classes }}"
        data-testid="bulk-action-{{ $action->getName() }}"
        @if($action->getLabel()) aria-label="{{ $action->getLabel() }}" @endif
        @if($action->getTooltip()) title="{{ $action->getTooltip() }}" @endif
        @if($disabled) disabled aria-disabled="true" @endif
>
    @if($action->getIcon())
        {!! $action->renderIconSvg($action->getIcon(), 'w-4 h-4') !!}
    @endif
    <span>{{ $action->getLabel() }}</span>
</button>
