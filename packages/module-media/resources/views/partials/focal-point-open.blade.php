{{-- The picker's way into one picture's focal point. --}}
<button
    type="button"
    wire:click="focusOn({{ $file->id }})"
    title="{{ __('wire-module-media::messages.focal_point') }}"
    data-testid="media-focal-open" @wireEl('media-focal-open')
    class="rounded-lg bg-white/90 p-1 text-gray-500 shadow-sm hover:text-gray-800 dark:bg-gray-900/90 dark:text-gray-400 dark:hover:text-gray-200"
>
    <span class="sr-only">{{ __('wire-module-media::messages.focal_point_set', ['name' => $file->name]) }}</span>
    {!! icon('outline:viewfinder-circle', 'h-3.5 w-3.5') !!}
</button>
