@php
    use NyonCode\WireCore\Infolists\Components\ImageEntry;

    assert($field instanceof ImageEntry);

    $spanClass = $field->getColumnSpanClass();
    $images = $field->getImageSources();
    $size = $field->getImageSize();
    $shape = $field->isCircular() ? 'rounded-full' : 'rounded-md';
@endphp

<div class="{{ $spanClass }}" @wireExtraAttributes($field)>
    @if($field->hasVisibleLabel())
        @include('wire-core::partials.entry-label', ['text' => $field->getLabel()])
    @endif

    <div class="text-sm">
        @if(count($images))
            <div @class(['flex items-center', $field->isStacked() ? '-space-x-2' : 'flex-wrap gap-2'])>
                @foreach($images as $image)
                    <img
                            src="{{ $image['url'] }}"@if($image['srcset']) srcset="{{ $image['srcset'] }}"@if($image['sizes']) sizes="{{ $image['sizes'] }}"@endif @endif
                            alt="{{ $field->getLabel() }}"
                            @class([
                                'object-cover',
                                $shape,
                                'ring-2 ring-white dark:ring-gray-800' => $field->isStacked(),
                            ])
                            style="width: {{ $size }}px; height: {{ $size }}px;"
                    />
                @endforeach
            </div>
        @else
            <span class="text-gray-500 dark:text-gray-400">{{ $field->getPlaceholder() ?? '-' }}</span>
        @endif
    </div>

    @if($field->hasActions())@include('wire-core::infolists.entry-actions')@endif
</div>
