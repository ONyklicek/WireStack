{{--
    A record in a frame — Foundation\View\RecordPreview. The one view behind the
    tag, the PreviewAction slide-over and a panel page's preview section.

    Variables: $url, $devices (list<PreviewDevice>), $device (the one it opens at), $widths
    (device => CSS width), $frameWidth,
    $sandbox (null = no attribute), $referrerPolicy, $title, $height, $refreshOn
    (list<string>), $newTabLink, $attributes.

    `wireRecordPreview` (the core dropdown bundle) holds the device and reloads the
    frame. The frame is `wire:ignore`: a host that re-renders on every keystroke
    would otherwise morph a fresh `src` into it whenever the application signs its
    URL per render, and reload the preview each time. The current URL rides on the
    root instead (`data-preview-src`), which morphs freely, and is what a reload
    reads.
--}}
@php
    $idleClasses = 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200';
    $activeClasses = 'bg-white text-gray-900 shadow-sm dark:bg-gray-700 dark:text-white';
@endphp
<div
    data-testid="record-preview" @wireEl('record-preview')
    data-preview-src="{{ $url }}"
    x-data="wireRecordPreview(@js(['device' => $device, 'widths' => $widths, 'refreshOn' => $refreshOn]))"
    {{ $attributes->class(['flex flex-col gap-2']) }}
>
    <div class="flex items-center gap-2" data-testid="record-preview-toolbar" @wireEl('record-preview-toolbar')>
        @if (count($devices) > 1)
            <div role="group" aria-label="{{ __('wire-core::messages.preview_devices') }}" class="inline-flex gap-0.5 rounded-lg bg-gray-100 p-0.5 dark:bg-gray-800">
                @foreach ($devices as $option)
                    <button
                        type="button"
                        data-testid="record-preview-device-{{ $option->value }}" @wireEl('record-preview-device')
                        x-on:click="device = @js($option->value)"
                        aria-pressed="{{ $option->value === $device ? 'true' : 'false' }}"
                        x-bind:aria-pressed="device === @js($option->value) ? 'true' : 'false'"
                        title="{{ $option->label() }}"
                        x-bind:class="{ @js($activeClasses): device === @js($option->value), @js($idleClasses): device !== @js($option->value) }"
                        @class(['rounded-md p-1.5 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500', $activeClasses => $option->value === $device, $idleClasses => $option->value !== $device])
                    >{!! icon($option->icon(), 'w-4 h-4') !!}<span class="sr-only">{{ $option->label() }}</span></button>
                @endforeach
            </div>
        @endif

        <div class="ms-auto flex items-center gap-1">
            <button
                type="button"
                data-testid="record-preview-reload" @wireEl('record-preview-reload')
                x-on:click="reload()"
                title="{{ __('wire-core::messages.preview_reload') }}"
                class="rounded-md p-1.5 {{ $idleClasses }} focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            >{!! icon('outline:arrow-path', 'w-4 h-4') !!}<span class="sr-only">{{ __('wire-core::messages.preview_reload') }}</span></button>

            @if ($newTabLink)
                <a
                    href="{{ $url }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-testid="record-preview-open" @wireEl('record-preview-open')
                    title="{{ __('wire-core::messages.preview_open') }}"
                    class="rounded-md p-1.5 {{ $idleClasses }} focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                >{!! icon('outline:arrow-top-right-on-square', 'w-4 h-4') !!}<span class="sr-only">{{ __('wire-core::messages.preview_open') }}</span></a>
            @endif
        </div>
    </div>

    <div class="flex justify-center overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900">
        <iframe
            wire:ignore
            x-ref="frame"
            src="{{ $url }}"
            title="{{ $title }}"
            loading="lazy"
            referrerpolicy="{{ $referrerPolicy }}"
            @if ($sandbox !== null) sandbox="{{ $sandbox }}" @endif
            data-testid="record-preview-frame" @wireEl('record-preview-frame')
            style="width: {{ $frameWidth }}; max-width: 100%; height: {{ $height }};"
            x-bind:style="{ width: widths[device] }"
            class="block border-0 bg-white transition-[width] duration-200"
        ></iframe>
    </div>
</div>
