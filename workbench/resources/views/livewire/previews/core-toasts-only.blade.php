{{-- Toasts → the three containers the docs mount, and nothing else on the page:
     the default top-right one comes from the layout, the two below are the
     docs' stack and capped pile. The capture fires the toasts. --}}
<div
    data-preview-root
    class="mx-auto min-h-[800px] w-full max-w-[1280px] overflow-hidden rounded-[36px] border border-slate-200 bg-[linear-gradient(180deg,_#f8fbff_0%,_#eef4fb_100%)] p-5 shadow-[0_30px_80px_rgba(148,163,184,0.24)]"
>
    <div data-preview-focus class="h-full rounded-[28px] border border-slate-200 bg-white p-8"></div>

    <x-wire-notifications::toast-container position="bottom-right" event-name="demo-stack" stack :duration="6000" />
    <x-wire-notifications::toast-container position="bottom-left" event-name="demo-max" :max="3" :duration="6000" />
</div>
