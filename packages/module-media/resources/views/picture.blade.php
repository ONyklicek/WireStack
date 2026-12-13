{{-- One media file as a <picture>, from NyonCode\WireModuleMedia\Support\MediaPicture.

     Every value arrives resolved: the AVIF source only where AVIF copies exist,
     `sizes` only beside a width srcset, and the focal point already written as
     `object-position` in `$style`. --}}
<picture @wireEl('media-picture')>
    @if ($avif)
        <source type="image/avif" srcset="{{ $avif }}" @if ($avifSizes) sizes="{{ $avifSizes }}" @endif>
    @endif
    <img
        src="{{ $src }}"
        @if ($srcset) srcset="{{ $srcset }}" @endif
        @if ($sizes) sizes="{{ $sizes }}" @endif
        alt="{{ $alt }}"
        @if ($width) width="{{ $width }}" @endif
        @if ($height) height="{{ $height }}" @endif
        @if ($class) class="{{ $class }}" @endif
        @if ($style !== '') style="{{ $style }}" @endif
        loading="{{ $loading }}"
        decoding="async"
    >
</picture>
