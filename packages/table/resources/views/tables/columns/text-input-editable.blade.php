{{-- TextInputColumn editable cell --}}
{{-- Variables: $column, $record, $state, $recordVersion --}}
@php
    $recordKey = $record->getKey();
    $columnName = $column->getName();
    $value = (string) ($state ?? '');
    $valueJson = json_encode($value);

    $hasPrefix = $column->getInputPrefix() !== null;
    $hasSuffix = $column->getInputSuffix() !== null;

    $inputClasses = $column->buildInputClasses($hasPrefix, $hasSuffix);
    $attrs = $column->buildInputAttributes();

    $saveOnBlur = $column->shouldSaveOnBlur() ? 'true' : 'false';
    $saveOnEnter = $column->shouldSaveOnEnter() ? 'true' : 'false';
    $liveValidation = $column->hasLiveValidation() ? 'true' : 'false';
    $debounce = $column->getLiveDebounce();

    $wireKey = "tic-{$recordKey}-{$columnName}";
@endphp

{{-- Optimistic value + rollback + optimistic-lock conflict handling + poll sync
     all live in the shared wireEditableCell component; this cell adds live
     validation, save-on-blur/enter, escape-to-revert and prefix/suffix chrome. --}}
<div wire:key="{{ $wireKey }}"
     wire:ignore.self
     x-data="wireEditableCell({
        island: 'data-region',
        value: {{ $valueJson }},
        recordVersion: '{{ $recordVersion }}',
        saveOnBlur: {{ $saveOnBlur }},
        saveOnEnter: {{ $saveOnEnter }},
        liveValidation: {{ $liveValidation }},
        debounce: {{ $debounce }},
     })"
     data-record-key="{{ $recordKey }}"
     data-column-name="{{ $columnName }}"
    data-testid="table-editable-{{ $columnName }}"
     data-msg-error="{{ __('wire-table::messages.error') }}"
     data-msg-save-failed="{{ __('wire-table::messages.save_failed') }}"
     data-msg-invalid="{{ __('wire-table::messages.invalid') }}"
     :data-error-lines="errorLines || null"
     class="relative"
>
    {!! $syncHtml !!}

    {{-- Prefix --}}
    @if($hasPrefix)
        <span class="absolute inset-y-0 left-0 flex items-center pl-2 text-gray-500 dark:text-gray-400 text-sm pointer-events-none">
            {{ $column->getInputPrefix() }}
        </span>
    @endif

    {{-- Input wrapper --}}
    <div class="relative">
        <input {!! $attrs !!}
               x-model="value"
               :readonly="saving"
               :aria-busy="saving"
               @focus="onFocus()"
               @blur="onBlur()"
               @keydown.enter.prevent="onEnter()"
               @keydown.escape="onEscape()"
               :class="{'{{ \NyonCode\WireCore\Foundation\View\Palette::getFieldStateClasses() }}': error, '{{ \NyonCode\WireCore\Foundation\View\Palette::getFieldStateClasses('success') }}': success}"
               x-ref="input"
               class="{{ $inputClasses }}"
        >

        {{-- Saving spinner --}}
        <span x-show="saving" x-cloak class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
            {!! $spinnerHtml !!}
        </span>

        {{-- Success check --}}
        <span x-show="success" x-cloak x-transition class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
            {!! $checkHtml !!}
        </span>

        {{-- Suffix --}}
        @if($hasSuffix)
            <span x-show="!saving && !success" class="absolute inset-y-0 right-0 flex items-center pr-2 text-gray-500 dark:text-gray-400 text-sm pointer-events-none">
                {{ $column->getInputSuffix() }}
            </span>
        @endif

        {{-- The error: plain text under the input, as wide as it and wrapping
             inside it — the cell is `whitespace-nowrap`, so `w-0` takes the text
             out of the column's intrinsic width and `min-w-full` gives the
             input's width back. On a card it is simply in the flow. In a table
             row that would move things: a cell is aligned to the middle of its
             row, so a row grown by one cell shifts every other cell's content
             down by half of it, and its own input up where the row was already
             taller. There it is laid out of the flow instead and the ROW makes
             the room, the same in every cell, so nothing in it moves — see
             `tables.partials.cell-error-styles` and `data-error-lines` on the
             root, which says how much room. --}}
        <p x-show="error" x-cloak x-text="error" x-ref="error"
           data-cell-error
           data-testid="table-editable-error"
           class="mt-1 w-0 min-w-full whitespace-normal break-words text-xs {{ \NyonCode\WireCore\Foundation\View\Palette::getStatusMessageClasses() }}"></p>
    </div>

    {{-- Helper text wraps inside the input's width instead of widening the
         column: the cell is `whitespace-nowrap` by default, `w-0` takes the text
         out of the cell's intrinsic width and `min-w-full` gives the input's
         width back. It goes invisible rather than away while an error shows, so
         the cell keeps its height. --}}
    @if($column->getHelperText())
        <p :class="error && 'invisible'" class="mt-1 w-0 min-w-full whitespace-normal break-words text-xs text-gray-500 dark:text-gray-400">
            {{ $column->getHelperText() }}
        </p>
    @endif
</div>
