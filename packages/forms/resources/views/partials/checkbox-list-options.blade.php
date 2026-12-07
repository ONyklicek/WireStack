{{-- The option grid of a CheckboxList. Shared by the flat and grouped layouts so
     the two can never drift apart.

     Included ONCE per grid, never once per option: an `@include` inside a
     `@foreach` is a view render per option, measured at 10.25 → 4.49 ms for a
     100-option list. The loop therefore lives in here rather than at the call
     site, which keeps the single Blade owner the two layouts share.
     `FormRenderCountTest` pins the per-option slope at zero.

     Variables: $field, $wireAttr, $options, $gridClasses, $descriptions (optional) --}}
@php
    $disabledKeys = \NyonCode\WireForms\Support\OptionKey::set($field->getDisabledOptionValues());
    $descriptions ??= $field->getDescriptions();
@endphp
<div class="{{ $gridClasses }}">
    @foreach($options as $value => $label)
        @php $off = $field->isDisabled() || isset($disabledKeys[(string) $value]); @endphp
        <div
            @class([
                'flex items-center gap-2',
                // A description wraps to its own line, under the label.
                'flex-wrap' => $descriptions !== [],
                'opacity-50' => $off && ! $field->isDisabled(),
            ])
            @if($field->isSearchable()) x-show="shows(@js((string) $value))" @endif
        >
            <input
                type="checkbox"
                id="{{ $field->getId() }}-{{ $value }}"
                data-testid="form-checklist-{{ $field->getStatePath() }}-{{ $value }}"
                {{ $wireAttr }}="{{ $field->getWireModelAttribute() }}"
                value="{{ $value }}"
                @if($off) disabled @endif
                class="rounded-sm border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500 transition-colors duration-150 dark:bg-gray-800 dark:border-gray-600"
            />
            <label for="{{ $field->getId() }}-{{ $value }}" class="text-sm text-gray-700 dark:text-gray-300">
                {{ $label }}
            </label>
            @if(isset($descriptions[$value]))
                <p class="w-full ps-6 text-xs text-gray-500 dark:text-gray-400">{{ $descriptions[$value] }}</p>
            @endif
        </div>
    @endforeach
</div>
