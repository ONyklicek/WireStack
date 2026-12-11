{{-- The library — the screen or the picker — opened where the library is
     tenant-scoped and there is no current tenant: the admin zone of an
     application whose tenants live in a zone of their own.

     The scope answers nothing there, so this is drawn in place of an empty
     library that reads as a lost one, and says the two ways out. The test hook
     goes on a container of our own, because the empty state is the shared
     one and carries the shared hook. --}}
<div class="rounded-xl border border-gray-200 bg-white px-6 py-12 dark:border-gray-800 dark:bg-gray-900" data-testid="media-no-tenant" @wireEl('media-no-tenant')>
    <x-wire::empty-state
        icon="outline:building-office-2"
        :heading="__('wire-module-media::messages.no_tenant_heading')"
        :description="__('wire-module-media::messages.no_tenant')"
    />
</div>
