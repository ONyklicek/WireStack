{{-- The focal point of one picture, from
     NyonCode\WireModuleMedia\Concerns\InteractsWithFocalPoint.

     Two ways to set it, and both are the whole control rather than one being a
     fallback for the other: a click on the picture, or the two numbers. The
     click target is a button laid over the picture, so it is reached with the
     keyboard — the arrow keys move the point a twentieth at a time — and named
     for a screen reader; the numbers are what a person who cannot point at
     the picture types.

     The point is a pair of fractions held in Alpine and entangled with the
     component, so a click moves the marker at once and nothing is sent until
     it is saved. --}}
<div
    x-data="{
        x: $wire.entangle('focalX'),
        y: $wire.entangle('focalY'),
        has() {
            return this.x !== null && this.x !== '' && this.y !== null && this.y !== '';
        },
        set(x, y) {
            const clamp = (value) => Math.min(1, Math.max(0, Math.round(value * 1000) / 1000));
            this.x = clamp(x);
            this.y = clamp(y);
        },
        place(event) {
            // Enter or Space on the button is a click with no position: the
            // keys below move the point instead.
            if (event.detail === 0) return;
            const box = event.currentTarget.getBoundingClientRect();
            this.set((event.clientX - box.left) / box.width, (event.clientY - box.top) / box.height);
        },
        nudge(dx, dy) {
            this.set((this.has() ? Number(this.x) : 0.5) + dx, (this.has() ? Number(this.y) : 0.5) + dy);
        },
    }"
    class="space-y-2"
    data-testid="media-focal" @wireEl('media-focal')
>
    <p class="text-[11px] font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('wire-module-media::messages.focal_point') }}</p>

    <div class="relative mx-auto w-fit">
        <img
            src="{{ $media->previewUrl('preview') }}"
            alt=""
            draggable="false"
            class="block max-h-48 rounded-sm select-none"
            @if ($media->placeholder) style="background-color: {{ $media->placeholder }}" @endif
            decoding="async"
        >
        <button
            type="button"
            x-on:click="place($event)"
            x-on:keydown.arrow-left.prevent="nudge(-0.05, 0)"
            x-on:keydown.arrow-right.prevent="nudge(0.05, 0)"
            x-on:keydown.arrow-up.prevent="nudge(0, -0.05)"
            x-on:keydown.arrow-down.prevent="nudge(0, 0.05)"
            aria-label="{{ __('wire-module-media::messages.focal_point_set', ['name' => $media->name]) }}"
            aria-describedby="wire-media-focal-hint-{{ $media->getKey() }}"
            data-testid="media-focal-target" @wireEl('media-focal-target')
            class="focus-visible:ring-primary-500 absolute inset-0 cursor-crosshair rounded-sm focus:outline-none focus-visible:ring-2"
        ></button>
        <span
            x-show="has()"
            x-cloak
            x-bind:style="'left: ' + (Number(x) * 100) + '%; top: ' + (Number(y) * 100) + '%'"
            data-testid="media-focal-marker" @wireEl('media-focal-marker')
            class="bg-primary-600 pointer-events-none absolute h-4 w-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white shadow-sm ring-1 ring-gray-950/40"
        ></span>
    </div>

    <p id="wire-media-focal-hint-{{ $media->getKey() }}" class="text-xs text-gray-500 dark:text-gray-400">
        {{ __('wire-module-media::messages.focal_point_hint') }}
        <span x-show="! has()">{{ __('wire-module-media::messages.focal_point_unset') }}</span>
    </p>

    <div class="grid grid-cols-2 gap-2">
        @foreach (['x', 'y'] as $axis)
            <label class="block">
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('wire-module-media::messages.focal_'.$axis) }}</span>
                <input
                    type="number"
                    min="0"
                    max="1"
                    step="0.01"
                    inputmode="decimal"
                    x-model="{{ $axis }}"
                    data-testid="media-focal-{{ $axis }}" @wireEl('media-focal-input')
                    class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1 text-base sm:text-sm dark:border-gray-700 dark:bg-gray-800"
                >
            </label>
        @endforeach
    </div>

    @foreach (['focalX', 'focalY'] as $property)
        @error($property)
            <p class="text-xs {{ \NyonCode\WireCore\Foundation\View\Palette::getStatusMessageClasses() }}">{{ $message }}</p>
        @enderror
    @endforeach

    <div class="flex gap-2">
        <button
            type="button"
            wire:click="saveFocalPoint"
            data-testid="media-focal-save" @wireEl('media-focal-save')
            class="bg-primary-600 hover:bg-primary-700 flex-1 rounded-lg px-3 py-1.5 text-sm font-medium text-white"
        >{{ __('wire-module-media::messages.focal_point_save') }}</button>
        <button
            type="button"
            wire:click="clearFocalPoint"
            data-testid="media-focal-clear" @wireEl('media-focal-clear')
            class="rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800"
        >{{ __('wire-module-media::messages.focal_point_clear') }}</button>
    </div>
</div>
