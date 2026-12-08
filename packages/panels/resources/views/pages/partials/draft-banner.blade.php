{{-- A draft kept in this browser (InteractsWithUnsavedChanges::remembersDraft()),
     offered back when the page arrives to find one. Inside the element that runs
     wireUnsavedChanges, whose draftAvailable / restoreDraft() / discardDraft()
     it reads. --}}
{{-- Variables: $unsavedChanges --}}
@if(isset($unsavedChanges['draftKey']))
    <div
        x-show="draftAvailable"
        x-cloak
        role="status"
        data-testid="form-draft-banner" @wireEl('form-draft-banner')
        class="flex flex-col gap-3 rounded-xl p-4 text-sm ring-1 sm:flex-row sm:items-center sm:justify-between {{ \NyonCode\WireCore\Foundation\View\Palette::getBannerClasses() }}"
    >
        <span class="flex items-center gap-2">
            {!! icon('outline:clock', 'h-5 w-5 shrink-0') !!}
            {{ __('wire-panels::messages.draft_available') }}
        </span>
        <span class="flex gap-2">
            <button type="button" x-on:click="restoreDraft()" data-testid="form-draft-restore"
                class="rounded-lg px-3 py-1.5 text-sm font-semibold focus:outline-none focus-visible:ring-2 {{ \NyonCode\WireCore\Foundation\View\Palette::getBannerActionClasses() }}">
                {{ __('wire-panels::messages.draft_restore') }}
            </button>
            <button type="button" x-on:click="discardDraft()" data-testid="form-draft-discard"
                class="rounded-lg px-3 py-1.5 text-sm font-medium {{ \NyonCode\WireCore\Foundation\View\Palette::getBannerLinkClasses() }}">
                {{ __('wire-panels::messages.draft_discard') }}
            </button>
        </span>
    </div>
@endif
