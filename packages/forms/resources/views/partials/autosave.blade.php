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
        x-bind:class="{
            'text-gray-500 dark:text-gray-400': status === 'pending' || status === 'saving' || status === 'saved',
            'text-amber-700 dark:text-amber-300': status === 'invalid' || status === 'error',
            'text-red-700 dark:text-red-300 font-medium': status === 'conflict',
        }"
        x-text="(@js($statusText))[status] ?? ''"
        data-testid="form-autosave-status"
    ></span>
</div>
