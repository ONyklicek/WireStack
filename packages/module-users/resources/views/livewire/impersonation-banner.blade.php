{{-- Who you are signed in as while impersonating, and the way back. --}}
<div
    role="status"
    data-testid="impersonation-banner" @wireEl('impersonation-banner')
    class="flex min-w-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm ring-1 {{ \NyonCode\WireCore\Foundation\View\Palette::getBannerClasses('warning', strong: true) }}"
>
    {!! icon('outline:eye', 'h-4 w-4 shrink-0') !!}
    <span class="truncate">{{ __('wire-module-users::messages.impersonating', ['name' => $name]) }}</span>
    <button
        type="button"
        wire:click="stop"
        wire:loading.attr="disabled"
        data-testid="impersonation-stop" @wireEl('impersonation-stop')
        class="shrink-0 rounded-md px-2 py-0.5 text-xs font-semibold focus:outline-none focus-visible:ring-2 {{ \NyonCode\WireCore\Foundation\View\Palette::getBannerActionClasses() }}"
    >{{ __('wire-module-users::messages.impersonation_stop') }}</button>
</div>
