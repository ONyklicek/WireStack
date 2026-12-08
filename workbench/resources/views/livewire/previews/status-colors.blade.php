<div class="mx-auto max-w-3xl space-y-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200 sm:p-8 dark:bg-gray-900 dark:ring-gray-800">
    <p class="text-sm text-gray-500 dark:text-gray-400">
        danger → <code>{{ \NyonCode\WireCore\Foundation\Colors\SemanticPalette::hue('danger') }}</code>,
        warning → <code>{{ \NyonCode\WireCore\Foundation\Colors\SemanticPalette::hue('warning') }}</code>,
        success → <code>{{ \NyonCode\WireCore\Foundation\Colors\SemanticPalette::hue('success') }}</code>
    </p>

    <section class="space-y-3" data-testid="status-banners">
        @include('wire-module-users::livewire.impersonation-banner', ['name' => 'Ada Lovelace'])
        <div x-data="{ draftAvailable: true, restoreDraft() {}, discardDraft() {} }">
            @include('wire-panels::pages.partials.draft-banner', ['unsavedChanges' => ['draftKey' => 'preview']])
        </div>
    </section>

    <section class="grid gap-4 sm:grid-cols-2" data-testid="status-fields">
        @foreach ($fields as $field)
            <div>@include($field->render()->name(), ['field' => $field])</div>
        @endforeach
    </section>
</div>
