@php

    use Illuminate\Database\Eloquent\Model;
    use NyonCode\WireCore\Actions\BaseAction;
    use NyonCode\WireCore\Actions\Contracts\ResolvesActionClick;
    use NyonCode\WireCore\Actions\Support\MountActionClickResolver;

    // Any action that renders as a menu row lands here — a row action with its
    // record, or a record-less one (a header action folded into a group).
    assert($action instanceof BaseAction);
    assert($record === null || $record instanceof Model);

    /** @var ResolvesActionClick $click */
    $click ??= new MountActionClickResolver();

    $url = $action->getUrl($record);
    // Decided on the real url, before a compiled skeleton's slot ($urlSlot)
    // stands in for it — the markup is shared by every row of a shape.
    $navigate = $url && $action->shouldNavigateTo($url);
    if (isset($urlSlot) && $url) {
        $url = $urlSlot;
    }
    $label = e($action->getLabel($record));
    $disabled = $action->isDisabled($record);
    $icon = $action->getIcon($record);
    $color = $action->getColor($record);
    $shortcutLabel = $action->getKeyboardShortcutLabel();
    $shortcutKeys = $action->getShortcutKeyExpression();
    // text-left: the button variant would otherwise center the label (UA default
    // for <button>), while <a> items align left — menu rows must match.
    $baseClasses = 'group '.\NyonCode\WireCore\Foundation\View\CoreClasses::get('wc-menu-item');

    if ($disabled) {
        $classes = "{$baseClasses} text-gray-400 dark:text-gray-500 cursor-not-allowed";
    } else {
        // Color resolution is owned by Foundation HasColor (ghost/menu-item surface).
        $classes = "{$baseClasses} {$action->getMenuItemColorClasses($color)}";
    }
@endphp

@if($url && !$disabled)
    <a href="{{ $url }}" @if($action->shouldOpenUrlInNewTab()) target="_blank" @elseif($navigate) {{ ($delegated ?? null) !== null ? 'x-navigate' : 'wire:navigate' }} @endif class="{{ $classes }}"
       role="menuitem" data-testid="menu-action-{{ $action->getName() }}">
        @if($icon)
            {!! $action->renderIconSvg($icon, \NyonCode\WireCore\Foundation\View\CoreClasses::get('wc-menu-icon')) !!}
        @endif
        <span class="flex-1">{{ $label }}</span>
        @if($shortcutLabel)
            <kbd class="ml-auto pl-2 text-[10px] font-mono text-gray-500 dark:text-gray-400">{{ $shortcutLabel }}</kbd>
        @endif
    </a>
@elseif($disabled)
    <span class="{{ $classes }}" role="menuitem" data-testid="menu-action-{{ $action->getName() }}" aria-disabled="true">
        @if($icon)
            {!! $action->renderIconSvg($icon, 'mr-3 h-4 w-4') !!}
        @endif
        <span class="flex-1">{{ $label }}</span>
    </span>
@else
    @php
        $actionName = $action->getName();
        $wireModifiers = $action->getWireClickModifiers();
        // Host-owned click expression: core stays agnostic of table/form methods.
        $wireClick = $click->clickHandler($action, $record);
    @endphp
    <button
            type="button"
            {{-- A host that makes the call itself (Contracts\DelegatesActionClick)
                 hands in its own attributes, already escaped, and gets no `wire:`
                 attribute. --}}
            @if(($delegated ?? null) !== null) {!! $delegated !!} @else wire:click{{ $wireModifiers }}="{{ $wireClick }}" @endif
            {{-- The host's close(), never the window's: in a host without one the
                 name resolves to window.close(), and Safari closes the tab. --}}
            @click="close !== window.close && close()"
            @if($shortcutKeys)
                x-on:keydown.{{ $shortcutKeys }}.window="{{ $action->getShortcutHandler($record !== null) }}"
            @endif
            class="{{ $classes }}"
            role="menuitem"
            data-testid="menu-action-{{ $actionName }}"
    >
        @if($icon)
            {!! $action->renderIconSvg($icon, \NyonCode\WireCore\Foundation\View\CoreClasses::get('wc-menu-icon')) !!}
        @endif
        <span class="flex-1">{{ $label }}</span>
        @if($shortcutLabel)
            <kbd class="ml-auto pl-2 text-[10px] font-mono text-gray-500 dark:text-gray-400">{{ $shortcutLabel }}</kbd>
        @endif
    </button>
@endif
