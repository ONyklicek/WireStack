{{-- CheckboxColumn cell --}}
@php
    /** @var bool $state */
    /** @var string $recordKey */
    /** @var string $columnName */
    /** @var bool $disabled */
    /** @var string $accentColorClass canonical accent from HasColor::getTextColorClasses */
    /** @var string $recordVersion optimistic-lock version (updated_at timestamp) */

    $wireKey = "chk-{$recordKey}-{$columnName}";
@endphp

{{-- x-ignore + data-cell-deferred: the cell becomes a component on the first
     event inside it, not with the page (core editable/deferred.js), so until
     then everything it shows is drawn here from the record. --}}
<div
    id="wc-{{ $wireKey }}"
    x-ignore data-cell-deferred
    x-data="wireEditableCell({
        island: 'data-region',
        value: {{ $state ? 'true' : 'false' }},
        recordVersion: '{{ $recordVersion }}',
        parse: (v) => v === true || v === 1 || v === '1' || v === 'true',
    })"
    data-record-key="{{ $recordKey }}"
    data-column-name="{{ $columnName }}"
    data-testid="table-editable-{{ $columnName }}"
>
    {!! $syncHtml !!}

    <input
        type="checkbox"
        @checked($state)
        :checked="value"
        :title="error"
        aria-label="{{ $columnName }}"
        @if($disabled) disabled @else @change="change($event.target.checked, $event)" :aria-busy="saving" @endif
        :class="{ 'ring-2 {{ \NyonCode\WireCore\Foundation\View\Palette::getFieldStateRingClasses() }}': error }"
        @class([
            'h-4 w-4 rounded-sm border-gray-300 dark:border-gray-600 dark:bg-gray-800 focus:ring-primary-500',
            $accentColorClass,
            'cursor-not-allowed opacity-50' => $disabled,
            'cursor-pointer' => ! $disabled,
        ])
    >

    {{-- Inline error (e.g. optimistic-lock conflict) — self-contained, no toast needed. --}}
    <p x-show="error" x-cloak x-text="error" class="mt-1 text-xs {{ \NyonCode\WireCore\Foundation\View\Palette::getStatusMessageClasses() }}"></p>
</div>
