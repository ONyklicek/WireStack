{{-- Every select surface, whichever control it draws: the combobox (Teleport +
     Floating UI, below), the browser's <select> (wire-core::partials.native-select),
     or both with the mobile breakpoint choosing (->nativeOnMobile()).

     One shared owner for the forms Select and BelongsToSelect and the table
     SelectFilter and TernaryFilter, panel and header row alike. Consumers
     resolve the mode through Foundation\Concerns\HasNativeControl and hand it
     in; the branching lives here once instead of in each of the seven views.
     Supports single and multiple selection and binds to a Livewire property
     path ($wire.entangle / wire:model) so the host component owns the state.

     The combobox markup is inline rather than a partial of its own on purpose:
     a Select costs one view render for its control, not two (FormRenderCountTest).

     Expected variables:
       $selectId         string                    DOM id for the trigger button
       $statePath        string                    Wire property path to entangle
       $options          array<array-key, string>  value => label map
       $optionDescriptions array<array-key, string> value => a second line under the
                                                   label, in the list and the touch
                                                   sheet; searched with it. Default [].
       $optionGroups     array<array-key, string>  value => the heading it sits under.
                                                   Grouped options must be consecutive
                                                   in $options; a heading is drawn where
                                                   the group changes, and searching it
                                                   finds its options. The native control
                                                   draws an <optgroup>. Default [].
       $placeholder      string|null               empty-state / clear label
       $multiple         bool                      multi-select mode (default false)
       $searchPrompt     string                    search input placeholder
       $noResultsMessage string                    shown when search matches nothing
       $disabled         bool                      disable the trigger (default false)
       $searchable       bool                      show the in-panel search input
                                                   (default true). When false the panel
                                                   is a plain option list, so searchable
                                                   and non-searchable selects share one
                                                   design. Ignored when $remoteSearch is
                                                   set (remote search needs the input).
       $hasError         bool                      apply error styling (default false)
       $panelFooter      string|null               extra HTML rendered at the bottom
                                                   of the dropdown panel (optional slot,
                                                   e.g. a "create new option" button)
       $remoteSearch     bool                      fetch options from the server as the
                                                   user types instead of filtering the
                                                   preloaded $options client-side. Calls
                                                   $wire.searchSelectOptions($statePath, term),
                                                   so the host must expose that method
                                                   (wire-forms WithForms). Default false.
       $loadingMessage   string                    shown while a remote search is in flight
       $live             bool                      entangle with the .live modifier so a
                                                   selection syncs to the server immediately
                                                   (fields with live()/afterStateUpdated,
                                                   table filters). Default false (deferred).
       $disabledValues   list<array-key>           option values shown but not pickable,
                                                   in both controls (Select::disabledOptions()).
                                                   Compared as strings. Default [].
       $nativeMode       NativeControlMode         Never (default) | Always | Mobile
       $mobileBreakpoint string                    where Mobile switches controls, and
                                                   where the combobox becomes a sheet
       $wireModel        string                    native binding attribute; defaults
                                                   to `wire:model.live` when $live
       $required         bool                      native `required` (default false)
       $selectedValues   list<string>|null         native first paint only
       $ariaLabel        string|null               native name in Mobile mode, where
                                                   the <label for> names the combobox
       $testId           string|null               native data-testid
       $touch            bool                      ->touchOnMobile(): below the breakpoint the
                                                   list opens as a full-height touch sheet
                                                   (44px+ rows, 16px, swipe down to close)
                                                   instead of the floating panel. Default false.
       $sheetTitle       string|null               the touch sheet's heading (the label)

     Bound to an enclosing Alpine component instead of a Livewire property (an
     editable table cell, which owns its own write):
       $stateExpression  string|null               JS expression read for the selection
                                                   instead of `$wire.entangle($statePath)`
       $commitExpression string|null               JS function expression called with the
                                                   new selection — a single select as it
                                                   is picked, a multiple one as its list
                                                   closes. The native control commits
                                                   through its own attributes.
       $part             'trigger'|'panel'|null    null (default) draws the whole combobox.
                                                   'trigger' draws one instance without its
                                                   list, which it borrows from the 'panel'
                                                   drawn once elsewhere — a <template> the
                                                   controller clones on first open, with
                                                   the options as data. So a hundred rows
                                                   of one column carry one list, not a
                                                   hundred.
       $panelId          string|null               the shared panel's DOM id (both parts)
--}}
@php
    $selectId ??= 'searchable-select';
    $placeholder ??= null;
    $multiple ??= false;
    $disabled ??= false;
    $hasError ??= false;
    $panelFooter ??= null;
    $remoteSearch ??= false;
    $loadingMessage ??= null;
    $searchable ??= true;
    $live ??= false;
    $nativeMode ??= \NyonCode\WireCore\Foundation\Enums\NativeControlMode::Never;
    $responsive = $nativeMode->isResponsive();
    $wireModel ??= $live ? 'wire:model.live' : 'wire:model';
    $required ??= false;
    $selectedValues ??= null;
    $ariaLabel ??= null;
    $testId ??= null;
    // Compared as strings on both sides: a PHP array key is an int whenever it
    // looks like one, and a disabled value may arrive either way.
    $disabledValues = array_map('strval', array_values($disabledValues ?? []));
    // Handed over as [value, label] pairs, not as an object: a JS object lists
    // integer-like keys in ascending order whatever order they were written in,
    // so a relationship select sorted by name would come out sorted by id.
    // Values go over as strings — what Object.entries() handed the controller
    // before, and so what a selection has always written back to the state.
    // A description and a heading ride along as a third and fourth element,
    // only where there is one: a plain list ships the bytes it always did.
    $optionDescriptions ??= [];
    $optionGroups ??= [];
    $optionPairs = [];
    if ($nativeMode->rendersCustom()) {
        foreach ($options as $optionValue => $optionLabel) {
            $pair = [(string) $optionValue, $optionLabel];
            $optionDescription = $optionDescriptions[$optionValue] ?? null;
            $optionGroup = $optionGroups[$optionValue] ?? null;

            if ($optionDescription !== null || $optionGroup !== null) {
                $pair[] = $optionDescription;
                $pair[] = $optionGroup;
            }

            $optionPairs[] = $pair;
        }
    }
    // Below sm the listbox becomes a bottom sheet (comfortable native-style
    // picker) instead of a trigger-anchored floating panel. Callers pass the
    // resolved value; a bare include falls back to the global config. When a
    // native twin owns that screen the sheet is never seen, so it is not drawn.
    $touch ??= false;
    $sheetTitle ??= null;
    // The floating panel never becomes a sheet when the phone has a native twin
    // or a touch sheet of its own — neither would ever be seen.
    $sheetOnMobile = ($sheetOnMobile ?? (bool) config('wire-core.mobile.sheet', true)) && ! $responsive && ! $touch;
    $mobileBreakpoint ??= \NyonCode\WireCore\Foundation\Support\MobileSheet::breakpoint();
    $sheetBpPx = \NyonCode\WireCore\Foundation\Support\MobileSheet::px($mobileBreakpoint);
    $sheetPanel = \NyonCode\WireCore\Foundation\Support\MobileSheet::panel($mobileBreakpoint);
    $sheetMotion = \NyonCode\WireCore\Foundation\Support\MobileSheet::motion($mobileBreakpoint);
    $sheetBackdrop = \NyonCode\WireCore\Foundation\Support\MobileSheet::backdropHide($mobileBreakpoint);
    // Remote search cannot work without the input; force it on in that mode.
    $showSearch = $searchable || $remoteSearch;
    $part ??= null;
    $panelId ??= null;
    // The shared list belongs to no one property; its triggers carry the binding.
    $statePath ??= '';
    $stateExpression ??= null;
    $commitExpression ??= null;
    // Where the selection lives: a Livewire property by default, or an
    // enclosing Alpine component that writes it itself. Built here because a
    // directive inside an attribute value is not something to lean on.
    $stateConfig = $stateExpression !== null
        ? 'state: '.$stateExpression.', commit: '.($commitExpression ?? 'null').', stateKey: '.\Illuminate\Support\Js::from($stateExpression).','
        : 'state: $wire.entangle(\''.$statePath.'\')'.($live ? '.live' : '').',';
@endphp

@if($nativeMode->rendersNative() && $part !== 'panel')
    {{-- In Mobile mode the <label for> points at the combobox trigger, so the
         twin takes its own id and carries its name itself; `required` would stop
         a form submitting on a desktop, where the twin is display:none. --}}
    @include('wire-core::partials.native-select', $responsive ? [
        'selectId' => $selectId.'-native',
        'required' => false,
        'ariaRequired' => $required,
        'visibilityClass' => \NyonCode\WireCore\Foundation\Support\MobileSheet::showBelow($mobileBreakpoint),
    ] : [
        'ariaRequired' => false,
        'ariaLabel' => null,
        'visibilityClass' => null,
    ])
@endif

@if($nativeMode->rendersCustom())
@include('wire-core::partials.floating-assets')

{{-- The $part branches below are raw `<?php if ?>`, not `@if`: Livewire wraps
     every `@if` in a morph-marker pair, and these never change for a drawn
     instance — a form's Select is always whole, a cell always a trigger — so
     the markers would be bytes for nothing on every Select (FormFieldPayloadTest). --}}
<?php if ($part !== 'panel'): ?>
<div
    {{-- Body registered as `wireSearchableSelect` in core's dropdown bundle
         (packages/core/resources/js/select/controller.js) — it is core's because
         seven surfaces across forms and table render this partial. Only the
         per-instance config is markup; `state` is built here because
         `$wire.entangle` is an Alpine magic, in scope only inside x-data. --}}
    x-data="wireSearchableSelect({
        {!! $stateConfig !!}
        statePath: @js($statePath),
        {!! $part === 'trigger' ? 'panel: '.\Illuminate\Support\Js::from($panelId).',' : '' !!}
        {{-- A trigger reads its id off its own element: drawn as a skeleton,
             its id carries a value spliced in per row, and that splice is an
             HTML one, not a JavaScript one. --}}
        selectId: @js($part === 'trigger' ? null : $selectId),
        multiple: @js($multiple),
        remote: @js($remoteSearch),
        initialOptions: @js($optionPairs),
        disabledValues: @js($disabledValues),
        placeholder: @js($placeholder ?? ''),
        sheetOnMobile: @js($sheetOnMobile),
        sheetBreakpoint: @js($sheetBpPx),
        touch: @js($touch),
        touchBreakpoint: @js($sheetBpPx),
    })"
    @class(['relative', \NyonCode\WireCore\Foundation\Support\MobileSheet::hideBelow($mobileBreakpoint) => $responsive])
    {{-- $deferred: Alpine leaves the combobox alone until the cell wakes it on
         the first touch (wireEditableCell::wakeSelect), so a grid of them does
         not start hundreds of comboboxes nobody opens. Until then the trigger
         shows the label the server wrote into it. --}}
    @if ($deferred ?? false) x-ignore data-select-deferred @endif
    @select-option-created.window="upsertOption($event.detail)"
    @select-option-updated.window="upsertOption($event.detail)"
>
    {{-- Every binding that re-renders reads through `$data` (`$data.open`, not
         `open`). wire:navigate can run an effect Alpine had already queued after
         this component's scope is gone — worst in the teleported panel, which
         lives outside it — and a bare name then throws "is not defined", or,
         for `open`, finds `window.open` and calls it ("Illegal invocation").
         Through `$data` it is only undefined. Handlers (@click) run on events
         and keep the short form. --}}
    <button
        type="button"
        id="{{ $selectId }}"
        data-testid="select-trigger" @wireEl('select-trigger')
        {!! $extraInputAttributes ?? '' !!}
        x-ref="trigger"
        @click="open = !open"
        @keydown.arrow-down.prevent="onArrowDown()"
        @keydown.arrow-up.prevent="onArrowUp()"
        @keydown.enter.prevent="onEnter()"
        @keydown.escape="open && $event.preventDefault(); open = false; activeIndex = -1"
        aria-haspopup="listbox"
        :aria-expanded="$data.open"
        :aria-activedescendant="$data.activeDescendant"
        @if($disabled) disabled @endif
        @class([
            'flex items-center justify-between gap-2 w-full rounded-md border border-gray-300 shadow-sm px-3 py-2 text-left text-sm',
            'bg-white dark:bg-gray-800 dark:border-gray-600 dark:text-white',
            'focus:border-primary-500 focus:ring-1 focus:ring-primary-500',
            'hover:border-gray-400 dark:hover:border-gray-500 transition-colors duration-150',
            'disabled:opacity-50 disabled:cursor-not-allowed',
            \NyonCode\WireCore\Foundation\View\Palette::getFieldStateBorderClasses() => $hasError,
            \NyonCode\WireCore\Foundation\Support\MobileSheet::touchTrigger($mobileBreakpoint) => $touch,
        ])
    >
        {{-- Truncated, never wrapped or stretched: a long label — or a multi-select's
             comma-joined list — would otherwise widen the trigger past a phone's
             edge. --}}
        {{-- $triggerText / $triggerTextClass: what the trigger says before Alpine
             starts. A caller that knows the selection passes it, so the first
             paint is not an empty box; x-text takes over once Alpine runs. --}}
        <span class="min-w-0 flex-1 truncate {{ $triggerTextClass ?? '' }}" x-text="$data.selectedLabel || $data.placeholder" :class="{ 'text-gray-500 dark:text-gray-400': ! $data.selectedLabel }">{{ $triggerText ?? '' }}</span>
        {!! icon('chevron-down', 'w-4 h-4', 'text-gray-500 dark:text-gray-400 shrink-0 transition-transform duration-150', '', [':class' => "{ 'rotate-180': \$data.open }"]) !!}
    </button>

    {{-- Floating listbox from sm up; bottom sheet on a phone (max-sm: classes,
         $float skips Floating UI) with a dimming backdrop. --}}
<?php endif; ?>
<?php if ($part === null): ?>
    <template x-teleport="body">
<?php elseif ($part === 'panel'): ?>
    {{-- The list a column's triggers share ($part above): cloned into <body> by
         the first trigger opened, with that trigger's scope. The options travel
         here, once, rather than in every trigger's x-data. --}}
    <template data-select-panel="{{ $panelId }}" data-options="{{ json_encode($optionPairs, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) }}" data-disabled-values="{{ json_encode($disabledValues) }}">
<?php endif; ?>
<?php if ($part !== 'trigger'): ?>
        <div>
            @if($sheetOnMobile)
                {{-- Backdrop: mobile-only, taps to close. --}}
                <div
                    x-show="$data.open"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    @click="open = false; activeIndex = -1"
                    data-sheet-backdrop
                    x-sheet-layer
                    class="{{ \NyonCode\WireCore\Foundation\Support\MobileSheet::BACKDROP }} {{ $sheetBackdrop }}"
                ></div>
            @endif

            <div
                x-ref="panel"
                x-show="$data.open"
                {{-- On a phone in touch mode this panel is hidden and the touch
                     sheet is open instead; a tap in that sheet is not "outside".
                     Nor is a press on the trigger, which toggles by itself: a
                     panel cloned from the column's template on the first open
                     registers this listener in the middle of that very click, and
                     took the click that opened it for one outside it — the first
                     press on a select cell opened and shut it again. --}}
                @click.outside="if (! touchNow && ! $clickedInside($event) && ! $refs.trigger?.contains($event.target)) { open = false; activeIndex = -1 }"
                @contextmenu.outside="if (! touchNow && ! $clickedInside($event) && ! $refs.trigger?.contains($event.target)) { open = false; activeIndex = -1 }"
                @if($sheetOnMobile) x-focus-trap="$data.open" tabindex="-1" data-sheet-bp="{{ $sheetBpPx }}" @endif
                x-transition:enter="transition ease-out duration-150"
                x-transition:enter-start="opacity-0 -translate-y-1 {{ $sheetOnMobile ? $sheetMotion : '' }}"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 -translate-y-1 {{ $sheetOnMobile ? $sheetMotion : '' }}"
                @class([
                    'absolute top-0 left-0 z-50 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-md shadow-lg max-h-60 overflow-auto',
                    $sheetPanel => $sheetOnMobile,
                    \NyonCode\WireCore\Foundation\Support\MobileSheet::hideBelow($mobileBreakpoint) => $touch,
                ])
                x-cloak
                style="display: none;"
            >
            @if($sheetOnMobile)
                @include('wire-core::partials.sheet-grabber', ['dismiss' => 'open = false; activeIndex = -1', 'breakpoint' => $mobileBreakpoint])
            @endif
            @if($showSearch)
            {{-- 16px below sm, as on the native twin: the input takes focus as the
                 list opens, and iOS Safari zooms the page into any control under
                 16px — on a phone the whole form looks pushed off the edge. --}}
            {{-- In a sheet the search stays pinned under the grabber while the list
                 scrolls, and marks the sheet as searchable: it opens at the large
                 height and keeps it as the results narrow (sheet.js). --}}
            <div @if($sheetOnMobile) data-sheet-search @endif @class(['p-2', \NyonCode\WireCore\Foundation\Support\MobileSheet::stickySearch($mobileBreakpoint) => $sheetOnMobile])>
                <input
                    type="text"
                    autocomplete="off"
                    x-model.debounce.300ms="search"
                    @keydown.arrow-down.prevent="onArrowDown()"
                    @keydown.arrow-up.prevent="onArrowUp()"
                    @keydown.enter.prevent="onEnter()"
                    @keydown.escape="open && $event.preventDefault(); open = false; activeIndex = -1"
                    placeholder="{{ $searchPrompt }}"
                    aria-label="{{ $searchPrompt }}"
                    data-testid="select-search" @wireEl('select-search')
                    class="w-full rounded-md border-gray-300 dark:bg-gray-700 dark:border-gray-600 dark:text-white text-base sm:text-sm focus:border-primary-500 focus:ring-primary-500 transition-colors duration-150 placeholder:text-gray-500 dark:placeholder:text-gray-400"
                    x-ref="searchInput"
                />
            </div>
            @endif

            {{-- In a sheet the rows are inset from the screen's edges, so a highlighted
                 row never runs into a phone's rounded corners. --}}
            <ul @class(['py-1', \NyonCode\WireCore\Foundation\Support\MobileSheet::listInset($mobileBreakpoint) => $sheetOnMobile]) role="listbox" :aria-activedescendant="$data.activeDescendant" @if($multiple) aria-multiselectable="true" @endif>
                @if($placeholder !== null && $placeholder !== '')
                    <li role="option" aria-selected="false">
                        <button
                            type="button"
                            @click="clear()"
                            data-testid="select-clear" @wireEl('select-clear')
                            class="w-full px-3 py-2 text-left text-sm text-gray-500 dark:text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-700 transition-colors duration-150"
                        >
                            {{ $placeholder }}
                        </button>
                    </li>
                @endif

                {{-- Rows, not options: a group's heading is a row of its own,
                     drawn where the group changes, and never one the keyboard
                     lands on (`index` counts options only). --}}
                <template x-for="row in ($data.filteredRows ?? [])" :key="row.key">
                    <li
                        :role="row.heading !== null ? 'presentation' : 'option'"
                        :aria-selected="row.heading !== null ? null : $data.isSelected?.(row.value)"
                        :aria-disabled="row.heading !== null ? null : $data.isOptionDisabled?.(row.value)"
                        :id="row.heading !== null ? null : $data.selectId + '-option-' + row.value"
                    >
                        <template x-if="row.heading !== null">
                            <div class="px-3 pb-1 pt-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400" data-testid="select-group" x-text="row.heading"></div>
                        </template>
                        <template x-if="row.heading === null">
                            <button
                                type="button"
                                @click="select(row.value)"
                                :disabled="$data.isOptionDisabled?.(row.value)"
                                :data-testid="'select-option-' + row.value"
                                @mouseenter="activeIndex = row.index"
                                class="flex items-center justify-between gap-2 w-full px-3 py-2 text-left text-sm dark:text-white transition-colors duration-150 disabled:opacity-40 disabled:cursor-not-allowed"
                                :class="{
                                    'bg-primary-50 dark:bg-primary-900/20 text-primary-600 dark:text-primary-400': $data.isSelected?.(row.value),
                                    'bg-gray-100 dark:bg-gray-700': $data.activeIndex === row.index && ! $data.isSelected?.(row.value),
                                    'hover:bg-gray-100 dark:hover:bg-gray-700': $data.activeIndex !== row.index && ! $data.isSelected?.(row.value) && ! $data.isOptionDisabled?.(row.value),
                                }"
                            >
                                <span class="min-w-0 break-words">
                                    <span class="block" x-text="row.label"></span>
                                    <span x-show="row.description" class="block text-xs text-gray-500 dark:text-gray-400" x-text="row.description"></span>
                                </span>
                                {!! icon('check', 'w-4 h-4', 'shrink-0', '', ['x-show' => '$data.isSelected?.(row.value)', 'x-cloak' => '']) !!}
                            </button>
                        </template>
                    </li>
                </template>

                @if($remoteSearch)
                    <li x-show="$data.loading" class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400" role="option" aria-disabled="true">
                        {{ $loadingMessage ?? __('Loading...') }}
                    </li>
                @endif

                <li x-show="! $data.loading && ($data.filteredOptions ?? []).length === 0" class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400" role="option" aria-disabled="true">
                    {{ $noResultsMessage }}
                </li>
            </ul>

            @if($panelFooter !== null && $panelFooter !== '')
                {!! $panelFooter !!}
            @endif
            </div>

            @if($touch)
                @include('wire-core::partials.select-touch-sheet')
            @endif
        </div>
    </template>
<?php endif; ?>
<?php if ($part !== 'panel'): ?>
</div>
<?php endif; ?>
@endif
