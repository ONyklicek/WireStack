{{-- Theming → Semantic Roles. CorePreview re-points wire-core.colors exactly as
     the docs' config does; this is the Blade under it, verbatim. --}}
<div
    data-preview-root
    class="mx-auto flex w-full max-w-[760px] items-center justify-center rounded-[32px] border border-slate-200 bg-[linear-gradient(180deg,_#f8fbff_0%,_#eef4fb_100%)] p-6 shadow-[0_30px_80px_rgba(148,163,184,0.24)]"
>
    <div data-preview-focus class="w-full space-y-4 rounded-[24px] border border-slate-200 bg-white p-8 shadow-sm">
        <div class="flex flex-wrap gap-2">
            @foreach (['primary', 'success', 'danger', 'warning', 'info', 'gray'] as $role)
                <x-wire::button :color="$role">{{ ucfirst($role) }}</x-wire::button>
            @endforeach
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach (['primary', 'success', 'danger', 'warning', 'info', 'gray'] as $role)
                <x-wire::badge :color="$role">{{ ucfirst($role) }}</x-wire::badge>
            @endforeach
        </div>
    </div>
</div>
