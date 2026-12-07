{{-- The actions of one docs section, drawn as the code above its screenshot
     declares them — and, for a modal variant, the modal it opens.

     Variables: $buttons (the actions), $record (what a record-bound action opens on),
     $opensModal (whether this variant opened its action on mount) --}}
<div
    data-preview-root
    class="mx-auto flex w-full max-w-[760px] items-center justify-center rounded-[32px] border border-slate-200 bg-[linear-gradient(180deg,_#f8fbff_0%,_#eef4fb_100%)] p-6 shadow-[0_30px_80px_rgba(148,163,184,0.24)]"
>
    <div data-preview-focus class="w-full rounded-[24px] border border-slate-200 bg-white p-8 shadow-sm">
        <div class="flex flex-wrap items-center justify-center gap-3">
            @foreach ($buttons as $action)
                {!! $action->render($record) !!}
            @endforeach
        </div>
    </div>

    @if ($opensModal)
        <x-wire-actions::modal-host :component="$this" />
    @endif
</div>
