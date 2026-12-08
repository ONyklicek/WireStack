@include('wire-core::partials.floating-assets')

@php
    $labels = $tabRegistry->labels();
    $selectedClasses = 'border-primary-500 text-primary-600 dark:text-primary-400';
    $idleClasses = 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200';
@endphp

<div
    @wireEl('tabs') x-data="wireTabs({{ (int) $active }})" {{ $attributes }}>
    {{-- Drawn here, not by an x-for, so the bar is on screen with the HTML. The
         object form of :class is what takes the server's classes off again:
         a string form would only add, leaving a tab marked twice. --}}
    <div class="flex flex-wrap gap-1 border-b border-gray-200 dark:border-gray-700" role="tablist">
        @foreach ($labels as $index => $label)
            <button
                type="button"
                role="tab"
                @click="active = {{ $index }}"
                aria-selected="{{ $tabRegistry->isActive($index) ? 'true' : 'false' }}"
                :aria-selected="active === {{ $index }}"
                :class="{ @js($selectedClasses): active === {{ $index }}, @js($idleClasses): active !== {{ $index }} }"
                @class(['-mb-px border-b-2 px-4 py-2 text-sm font-medium focus:outline-none', $selectedClasses => $tabRegistry->isActive($index), $idleClasses => ! $tabRegistry->isActive($index)])
            >{{ $label }}</button>
        @endforeach
        {{-- A panel published before the registry existed still registers itself. --}}
        <template x-for="(label, i) in tabs" :key="i">
            <button
                type="button"
                role="tab"
                @click="active = i"
                x-text="label"
                :aria-selected="active === i"
                :class="active === i
                    ? @js($selectedClasses)
                    : @js($idleClasses)"
                class="-mb-px border-b-2 px-4 py-2 text-sm font-medium focus:outline-none"
            ></button>
        </template>
    </div>
    <div class="pt-4">
        {{ $slot }}
    </div>
</div>
