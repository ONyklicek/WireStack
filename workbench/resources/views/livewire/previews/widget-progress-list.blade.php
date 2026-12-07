{{-- Widgets laid out the way a dashboard would, with nothing around them that
     the docs code above the shot does not declare.

     Variables: $widgets (the widgets, in grid order), $grid (the grid's column classes) --}}
<div
    data-preview-root
    class="mx-auto w-full max-w-[1280px] overflow-hidden rounded-[36px] border border-slate-200 bg-[linear-gradient(180deg,_#f8fbff_0%,_#eef4fb_100%)] p-5 shadow-[0_30px_80px_rgba(148,163,184,0.24)]"
>
    <div data-preview-focus class="rounded-[28px] border border-slate-200 bg-white p-7">
        <div data-preview-chrome class="mb-6">
            <p class="text-xs font-semibold uppercase tracking-[0.28em] text-sky-700/80">Widgets</p>
            <h2 class="mt-1 text-2xl font-semibold text-slate-900">Server-rendered · no JavaScript</h2>
        </div>

        <div class="grid grid-cols-1 items-start gap-6 {{ $grid }}">
            @foreach ($widgets as $widget)
                {!! $widget !!}
            @endforeach
        </div>
    </div>
</div>
