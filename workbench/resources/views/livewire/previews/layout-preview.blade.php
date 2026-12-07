@if (in_array($variant, ['blade-tabs', 'blade-wizard', 'icons'], true))
{{-- Docs screenshots: each branch is the Blade block printed above its shot. --}}
<div
    data-preview-root
    class="mx-auto w-full max-w-[760px] rounded-[32px] border border-slate-200 bg-[linear-gradient(180deg,_#f8fbff_0%,_#eef4fb_100%)] p-6 shadow-[0_30px_80px_rgba(148,163,184,0.24)]"
>
    <div data-preview-focus class="w-full rounded-[24px] border border-slate-200 bg-white p-8 shadow-sm dark:border-gray-800 dark:bg-gray-900">
        @if ($variant === 'blade-tabs')
            <x-wire::tabs>
                <x-wire::tab label="Profile">
                    <p class="text-sm text-gray-600 dark:text-gray-300">Your name, your photo and the e-mail address other people see.</p>
                </x-wire::tab>
                <x-wire::tab label="Security">
                    <p class="text-sm text-gray-600 dark:text-gray-300">Your password, two-factor authentication and active sessions.</p>
                </x-wire::tab>
                <x-wire::tab label="Billing">
                    <p class="text-sm text-gray-600 dark:text-gray-300">Your plan, payment method and past invoices.</p>
                </x-wire::tab>
            </x-wire::tabs>
        @elseif ($variant === 'blade-wizard')
            <x-wire::wizard>
                <x-wire::step label="Account">
                    <p class="text-sm text-gray-600 dark:text-gray-300">Choose a name and an e-mail address for the new account.</p>
                </x-wire::step>
                <x-wire::step label="Team">
                    <p class="text-sm text-gray-600 dark:text-gray-300">Invite the people who will work with you.</p>
                </x-wire::step>
                <x-wire::step label="Confirm">
                    <p class="text-sm text-gray-600 dark:text-gray-300">Check the details and create the account.</p>
                </x-wire::step>
            </x-wire::wizard>
        @else
            @php
                $icons = [
                    'envelope', 'pencil', 'trash', 'user', 'funnel', 'cog-6-tooth', 'document-text', 'magnifying-glass',
                    'outline:envelope', 'outline:pencil', 'outline:trash', 'outline:user', 'outline:funnel', 'outline:cog-6-tooth', 'outline:document-text', 'outline:magnifying-glass',
                ];
            @endphp

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($icons as $name)
                    <div class="flex flex-col items-center gap-2 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        <x-wire::icon :name="$name" class="h-6 w-6 text-gray-700 dark:text-gray-200" />
                        <code class="text-xs text-gray-500 dark:text-gray-400">{{ $name }}</code>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@else
<div class="mx-auto w-full max-w-[760px] space-y-8 p-6">
    <div class="rounded-2xl border border-slate-200 bg-white p-6" data-demo="tabs">
        <x-wire::tabs>
            <x-wire::tab label="Profile"><div class="text-sm" data-panel="Profile">Profile panel content</div></x-wire::tab>
            <x-wire::tab label="Security"><div class="text-sm" data-panel="Security">Security panel content</div></x-wire::tab>
            <x-wire::tab label="Billing"><div class="text-sm" data-panel="Billing">Billing panel content</div></x-wire::tab>
        </x-wire::tabs>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6" data-demo="wizard">
        <x-wire::wizard>
            <x-wire::step label="Account"><div class="text-sm" data-step="Account">Account step content</div></x-wire::step>
            <x-wire::step label="Team"><div class="text-sm" data-step="Team">Team step content</div></x-wire::step>
            <x-wire::step label="Confirm"><div class="text-sm" data-step="Confirm">Confirm step content</div></x-wire::step>
        </x-wire::wizard>
    </div>
</div>
@endif
