@aware(['tabRegistry' => null])

@php
    $index = $tabRegistry instanceof \NyonCode\WireCore\Foundation\View\TabRegistry ? $tabRegistry->add($label) : null;
@endphp

@if ($index !== null)
    {{-- Only the panels that start hidden are cloaked, so the active one is on
         screen before Alpine starts. No x-data of its own: x-show reads the
         tab set's `active`, one Alpine component fewer per panel. --}}
    <div
        x-show="active === {{ $index }}"
        @unless ($tabRegistry->isActive($index)) x-cloak @endunless
        role="tabpanel"
        {{ $attributes }}
    >
        {{ $slot }}
    </div>
@else
    <div
        x-data="{ index: null }"
        x-init="index = registerTab(@js($label))"
        x-show="active === index"
        x-cloak
        role="tabpanel"
        {{ $attributes }}
    >
        {{ $slot }}
    </div>
@endif
