{{--
    The autosave controller and its indicator — `InteractsWithAutosave` on the
    host. Put it anywhere inside the component, near the form:

        @include('wire-forms::partials.autosave', ['config' => $this->autosaveConfig(delay: 2000)])

    `data-status` carries the state for a test or a stylesheet:
    idle | pending | saving | saved | invalid | conflict | error.
--}}
@php
    $config = $config ?? [];
    $statusText = [
        'pending' => trans('wire-forms::fields.autosave.pending'),
        'saving' => trans('wire-forms::fields.autosave.saving'),
        'saved' => trans('wire-forms::fields.autosave.saved'),
        'invalid' => trans('wire-forms::fields.autosave.invalid'),
        'conflict' => trans('wire-forms::fields.autosave.conflict'),
        'error' => trans('wire-forms::fields.autosave.error'),
    ];
    // The colours come from the roles, so re-pointing `warning` or `danger`
    // repaints the indicator with every other state on the page.
    $muted = 'text-gray-500 dark:text-gray-400';
    $warning = \NyonCode\WireCore\Foundation\Colors\TextPalette::text('warning');
    $danger = \NyonCode\WireCore\Foundation\Colors\TextPalette::text('danger').' font-medium';
    $statusTone = [
        'pending' => $muted,
        'saving' => $muted,
        'saved' => $muted,
        'invalid' => $warning,
        'error' => $warning,
        'conflict' => $danger,
    ];
@endphp
{{-- The controller lives in the fields bundle; delivered here like every field that uses it. --}}
@include('wire-forms::partials.field-assets')
<div
    x-data="wireAutosave(@js($config))"
    data-testid="form-autosave"
    x-bind:data-status="status"
    role="status"
    aria-live="polite"
    class="inline-flex items-center gap-1.5 text-xs"
>
    <span
        x-cloak
        x-show="status !== 'idle'"
        x-bind:class="(@js($statusTone))[status] ?? ''"
        x-text="(@js($statusText))[status] ?? ''"
        data-testid="form-autosave-status"
    ></span>
</div>
