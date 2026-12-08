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
{{-- x-ignore + data-cell-deferred: the cell becomes a component on the first
     event inside it, not with the page (core editable/deferred.js), so until
     then everything it shows is drawn here from the record. --}}
<div id="wc-{{ $wireKey }}"
     x-ignore data-cell-deferred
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
        {{-- Bound by wireEditableCell::bindInput() — value, the lock while a
             write is out, focus / blur / Enter / Escape and the state colours —
             rather than by nine Alpine directives per cell, which on a grid of a
             thousand cells were half a second of start-up. --}}
        <input {!! $attrs !!}
               value="{{ $value }}"
               data-cell-input
               class="{{ $inputClasses }}"
        >

        {{-- The spinner, the check and the validation message are drawn once
             per column (text-input-decor, beside the rows) and put here by
             wireEditableCell the first time the cell needs one of them — most
             cells never save, and every one of those elements was a node and
             Alpine directives on each cell of the page for nothing. The slot is
             left alone by the morph once filled (see decorate()). --}}
        <span data-cell-decor="{{ $column->getCellPanelKey() }}" class="contents"></span>

        {{-- Suffix --}}
        @if($hasSuffix)
            <span x-show="!saving && !success" class="absolute inset-y-0 right-0 flex items-center pr-2 text-gray-500 dark:text-gray-400 text-sm pointer-events-none">
                {{ $column->getInputSuffix() }}
            </span>
        @endif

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
