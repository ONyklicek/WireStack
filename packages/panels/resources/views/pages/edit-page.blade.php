{{-- Resource edit page: optional heading over the resource's form. --}}
<div class="wire-resource-page space-y-4 sm:space-y-6" @if(($clusterNavigation ?? null)?->frame()) data-cluster-frame="{{ $clusterNavigation->frame() }}" @endif>
    @include('wire-panels::pages.partials.header')

    @include('wire-panels::pages.partials.page-widgets', ['pageWidgets' => $headerWidgets])

    {{-- The warning before unsaved input is left behind, when the page wants
         it: `wireUnsavedChanges` compares the form's state with what was last
         saved, and holds off while a save is in flight. --}}
    <form
        wire:submit="save"
        class="space-y-4 sm:space-y-6"
        @if($unsavedChanges) x-data="wireUnsavedChanges(@js($unsavedChanges))" x-bind:inert="restoring" x-bind:aria-busy="restoring" @endif
    >
        @include('wire-panels::pages.partials.draft-banner')

        {{ $this->form }}

        @include('wire-panels::pages.partials.form-actions')
    </form>

    @include('wire-panels::pages.partials.record-preview')

    @foreach($relationManagers as $manager)
        @livewire($manager, ['ownerRecord' => $ownerRecord], key('rm-'.$loop->index))
    @endforeach

    @include('wire-panels::pages.partials.page-widgets', ['pageWidgets' => $footerWidgets])

    @include('wire-panels::pages.partials.action-modals')
</div>
