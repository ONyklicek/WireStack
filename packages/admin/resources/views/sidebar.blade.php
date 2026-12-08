{{-- The menu, from NyonCode\WireAdmin\View\Sidebar.

     Every arrangement decision here belongs to Workspace: which group, in what
     order, under what heading, with what icon and badge, and whether an entry is
     reachable at all. This file decides how that looks, and nothing else — which
     is why it holds no key→URL map. An entry with no URL is a registered thing
     this zone does not route, drawn as an unlinked row rather than left out, so
     a half-routed application can see what it is missing.

     **One element, two shapes.** The drawer a phone slides open and the column a
     desktop keeps are the same `<aside>` moved by a transform, not two copies of
     the menu behind media queries. Two copies would mean every `data-testid` in
     here appears twice, and every test and driver that counts entries would
     silently be counting double. --}}

{{-- The dimming layer behind the phone drawer. Its own element rather than a
     pseudo-element on the aside, because it has to sit *under* the menu and
     *over* the page, and tapping it closes. --}}
<div
    x-data
    x-show="$store.wireAdmin?.mobile"
    x-cloak
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    x-on:click="$store.wireAdmin.closeMobile()"
    data-testid="admin-sidebar-overlay" @wireEl('admin-sidebar-overlay')
    class="fixed inset-0 z-40 bg-gray-900/50 backdrop-blur-[1px] lg:hidden"
></div>

<aside
    data-testid="admin-sidebar" @wireEl('admin-sidebar')
    {{-- Arrow keys, Home/End and type-ahead over the rows (wireNavKeys, the
         package's bundle). On the aside rather than the nav, so the rows, the
         pinned copies and the filter above them are one sequence. --}}
    x-data="wireNavKeys"
    x-on:keydown="move($event)"
    x-on:keydown.escape.window="$store.wireAdmin.closeMobile()"
    {{-- An open drawer keeps the keyboard inside it: without this, Tab walked
         on through the page *behind* the dimming layer, to controls nobody
         could see. Alpine's focus trap (bundled with Livewire) also hands focus
         back to whatever opened the drawer when it closes, however it closes —
         Escape, the dimming layer, the close button or a link. `noautofocus`
         because the first focusable element here is the brand link; the store
         puts the caret on the first menu row instead. --}}
    x-trap.noautofocus="$store.wireAdmin?.mobile"
    x-bind:class="$store.wireAdmin?.mobile ? 'translate-x-0 shadow-2xl' : '-translate-x-full'"
    {{-- The width is not bound. It was, and binding it is what made a collapsed
         menu open to 288 pixels on every page load and slide shut again: Alpine
         cannot answer before the first paint, and `transition-[width]` turned
         that one wrong frame into a third of a second of animation. It is now
         `partials/rail.blade.php`'s, decided from `<html data-rail>` before the
         body is parsed — which is also why `lg:w-64` can finally sit here as an
         ordinary class. The rail's rule is an attribute selector and outranks
         it, so the two no longer compete on sheet order. --}}
    class="wire-admin-sidebar fixed inset-y-0 start-0 z-50 flex w-72 flex-col border-e border-gray-200 bg-white transition-transform duration-200 motion-reduce:transition-none lg:sticky lg:top-0 lg:z-auto lg:h-dvh lg:w-64 lg:shrink-0 lg:translate-x-0 lg:shadow-none lg:transition-[width] dark:border-gray-800 dark:bg-gray-900 {{ $drawerOnly ? 'lg:hidden' : '' }}"
>
    {{-- A `<header>`, not a `<div>`, and that is the whole of how the logo row
         stays level with the top bar beside it. Both are the shell's top band;
         both are `h-16`; and in compact `--spacing` drops, which takes a row
         written as `h-16` to 44.8 pixels. The bar is pinned back by element name
         in `wire-core::partials.density` — so the cheapest way for this row to
         hold the same height is to *be* the same element, rather than to repeat
         the number here and let the two drift apart.

         Measured before: 64px bar against a 44.8px logo row, the rule under the
         logo sitting 19 pixels above the one it continues. --}}
    <header class="flex h-16 shrink-0 items-center justify-between border-b border-gray-200 dark:border-gray-800">
        <x-wire-admin::brand />

        {{-- Closing from inside the drawer. A phone user whose thumb is on the
             menu should not have to reach the dimmed strip beside it. --}}
        <button
            type="button"
            x-on:click="$store.wireAdmin.closeMobile()"
            data-testid="admin-sidebar-close" @wireEl('admin-sidebar-close')
            class="me-3 shrink-0 rounded-lg p-2 text-gray-500 hover:bg-gray-100 hover:text-gray-600 lg:hidden dark:hover:bg-gray-800 dark:hover:text-gray-300"
        >
            <span class="sr-only">{{ __('wire-admin::messages.close_menu') }}</span>
            {!! icon('outline:x-mark', 'h-5 w-5') !!}
        </button>
    </header>

    <nav
        id="wire-admin-nav"
        aria-label="{{ __('wire-admin::messages.navigation') }}"
        class="flex-1 overflow-x-hidden overflow-y-auto p-3"
        @if ($filter)
            x-data="wireNavFilter"
            x-on:keydown.window="focusFromShortcut($event)"
        @endif
    >
        @if ($filter)
            {{-- The filter. Hidden in the rail: 64 pixels have no room for a
                 field, and ⌘K is the answer there. It narrows what is drawn and
                 keeps it looking like itself; it is not a second search. --}}
            <div data-rail-hide class="mb-4">
                <label class="sr-only" for="wire-admin-nav-filter">{{ __('wire-admin::messages.filter') }}</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-2.5 text-gray-400">{!! icon('outline:funnel', 'h-4 w-4') !!}</span>
                    <input
                        id="wire-admin-nav-filter"
                        type="search"
                        x-ref="filter"
                        x-model="query"
                        x-on:keydown.escape="escape($event)"
                        x-on:keydown.down="enter($event)"
                        placeholder="{{ __('wire-admin::messages.filter') }}"
                        autocomplete="off"
                        data-testid="admin-nav-filter" @wireEl('admin-nav-filter')
                        class="w-full rounded-lg border border-gray-200 bg-gray-50 py-1.5 ps-8 pe-7 text-base sm:text-sm text-gray-900 placeholder:text-gray-500 dark:placeholder:text-gray-400 focus:border-primary-500 focus:bg-white focus:ring-1 focus:ring-primary-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 dark:focus:bg-gray-900"
                    >
                    <kbd x-show="query === ''" class="pointer-events-none absolute inset-y-0 end-2 my-auto h-5 rounded-sm border border-gray-200 px-1.5 text-[11px] leading-5 text-gray-500 dark:text-gray-400 dark:border-gray-700">/</kbd>
                </div>

                {{-- Read by a screen reader as the list changes, in the
                     translation's own plural for each count. --}}
                <p class="sr-only" aria-live="polite" x-text="matches === null ? '' : (@js($filterMessages)[matches] ?? '')"></p>

                <p
                    x-show="matches === 0"
                    x-cloak
                    data-testid="admin-nav-filter-empty" @wireEl('admin-nav-filter-empty')
                    class="px-3 pt-3 text-sm text-gray-500 dark:text-gray-400"
                >{{ __('wire-admin::messages.filter_none') }}</p>
            </div>
        @endif

        @if ($memorySection)
            @livewire('wire-admin.nav-pins', ['zone' => $zone, 'current' => $activeKey, 'linkedOnly' => $linkedOnly], key('wire-admin-nav-pins'))
        @endif

        @forelse ($groups as $group)
            {{-- A collapsible group carries its own open state, keyed by the group
                 slug so two menus in one application never share one. Restored
                 from localStorage on init, which is what makes folding survive the
                 next page — a menu that forgets is worse than one that cannot
                 fold. --}}
            <div
                class="mb-5 last:mb-0"
                data-testid="admin-nav-group" @wireEl('admin-nav-group')
                data-nav-group
                data-group="{{ $group->getKey() }}"
                @if ($group->isCollapsible())
                    x-data="{
                        open: {{ $group->isCollapsed() ? 'false' : 'true' }},
                        key: 'wire-admin.nav.{{ $group->getKey() }}',
                        init() {
                            const stored = window.localStorage?.getItem(this.key);

                            if (stored !== null) this.open = stored === '1';

                            this.$watch('open', (value) => window.localStorage?.setItem(this.key, value ? '1' : '0'));
                        },
                    }"
                @endif
            >
                {{-- What the rail puts where the heading was. Without it the
                     groups run together into one undivided column of icons —
                     the folding is still there, the fact that it is *grouped* is
                     not. First group excluded: a rule above the first row is a
                     line under the brand, not a divider. --}}
                @unless ($loop->first)
                    <div
                        data-rail-only
                        aria-hidden="true"
                        data-testid="admin-nav-rail-divider" @wireEl('admin-nav-rail-divider')
                        class="mx-auto mb-3 h-px w-8 bg-gray-200 dark:bg-gray-700"
                    ></div>
                @endunless

                @if ($group->hasVisibleLabel())
                    {{-- Hidden in the rail rather than removed: the group still
                         owns its entries, and a heading that shrank to an ellipsis
                         in 64 pixels is what made the collapsed menu look like a
                         column of stubs. --}}
                    <div data-rail-hide>
                    @if ($group->isCollapsible())
                        <button
                            type="button"
                            x-on:click="open = ! open"
                            data-nav-focus
                            x-bind:aria-expanded="open ? 'true' : 'false'"
                            aria-controls="wire-admin-group-{{ $group->getKey() }}"
                            data-testid="admin-nav-heading" @wireEl('admin-nav-heading')
                            data-collapsible="true"
                            class="flex w-full items-center gap-2 rounded-lg px-3 py-1.5 text-[11px] font-semibold tracking-wider text-gray-500 uppercase transition hover:text-gray-600 dark:hover:text-gray-300"
                        >
                            @if ($group->getIcon())
                                {!! icon($group->getIcon(), 'h-3.5 w-3.5') !!}
                            @endif
                            <span class="flex-1 truncate text-start">{{ $group->getLabel() }}</span>
                            <span x-bind:class="open || 'rotate-180'" class="transition">{!! icon('outline:chevron-up', 'h-3.5 w-3.5') !!}</span>
                        </button>
                    @else
                        <p
                            data-testid="admin-nav-heading" @wireEl('admin-nav-heading')
                            class="flex items-center gap-2 px-3 py-1.5 text-[11px] font-semibold tracking-wider text-gray-500 dark:text-gray-400 uppercase"
                        >
                            @if ($group->getIcon())
                                {!! icon($group->getIcon(), 'h-3.5 w-3.5') !!}
                            @endif
                            <span class="truncate">{{ $group->getLabel() }}</span>
                        </p>
                    @endif
                    </div>
                @endif

                {{-- `|| railed` is not a nicety. A collapsible group that was
                     folded shut stays folded when the menu narrows — and the
                     heading that would unfold it is hidden in the rail, so the
                     entries under it become unreachable rather than merely
                     hidden. The rail has no folding, so it shows everything. --}}
                <ul
                    id="wire-admin-group-{{ $group->getKey() }}"
                    class="mt-1 space-y-0.5"
                    @if ($group->isCollapsible()) x-show="open || $store.wireAdmin?.filtering || $store.wireAdmin?.railed" x-collapse x-cloak @endif
                >
                    @foreach ($group->getItems() as $key => $item)
                        @include('wire-admin::partials.nav-item', [
                            'item' => $item,
                            'itemKey' => $key,
                            'active' => $active,
                        ])
                    @endforeach
                </ul>
            </div>
        @empty
            {{-- Nothing registered. An empty column reads as a broken menu, so it
                 says which of the two it is. --}}
            <p data-testid="admin-nav-empty" @wireEl('admin-nav-empty') class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400">
                {{ __('wire-admin::messages.empty') }}
            </p>
        @endforelse
    </nav>

    {{-- A branch the visitor unfolded on an earlier page, unfolded before this one
         paints. The choice lives in localStorage, which the server cannot read,
         and Alpine starts late on a heavy page — seconds, on a large table — so
         waiting for each row's init() showed the menu folded and then jumped.
         Runs as the parser reaches it, below the menu it touches; Alpine's init()
         then reads the same stored value, so the two agree. The branch holding
         the current page is open on the server already and is left alone, as
         init() leaves it. --}}
    <script data-wire-admin-subnav>
        document.currentScript.parentElement.querySelectorAll('[data-nav-sub]:not([data-nav-sub-current])').forEach((row) => {
            try {
                if (window.localStorage.getItem(row.getAttribute('data-nav-sub')) !== '1') return;
            } catch (e) {
                return;
            }
            row.querySelector(':scope > [data-nav-sub-list]')?.removeAttribute('x-cloak');
            row.querySelector('[data-nav-sub-chevron]')?.classList.remove('-rotate-90');
        });
    </script>

    {{-- The foot of the column: the account menu and the collapse button, when
         `wire-admin.layout` puts them here — the button under the account.
         `shrink-0`, so a long menu scrolls inside the nav above rather than
         squeezing this. Not drawn at all when nothing is placed here: an empty
         rule over the last row of the menu is a visible mistake.

         On a phone this is in the drawer, so the account is one tap behind the
         menu button there — the top bar then does not say who is signed in. --}}
    @if ($footerUser || $footerRailToggle)
        <div data-testid="admin-sidebar-footer" @wireEl('admin-sidebar-footer') class="shrink-0 space-y-1 border-t border-gray-200 p-2 dark:border-gray-800">
            @if ($footerUser)
                @include('wire-admin::partials.user-menu', ['place' => 'sidebar', 'user' => $user, 'userMenu' => $userMenu])
            @endif
            @if ($footerRailToggle)
                @include('wire-admin::partials.rail-toggle', ['place' => 'sidebar'])
            @endif
        </div>
    @endif

    {{-- The foot of the drawer, on a phone only. The top bar owns these two from
         `sm` up and has no room for them below it; the drawer is the one piece of
         shell chrome a phone always has, and it does not depend on whether the
         application passed its own user menu. --}}
    <div class="space-y-2 border-t border-gray-200 p-3 sm:hidden dark:border-gray-800">
        <div class="flex items-center justify-between gap-3">
            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('wire-admin::messages.theme_label') }}</span>
            @include('wire-admin::partials.preferences', ['variant' => 'nav', 'only' => 'theme'])
        </div>

        <div class="flex items-center justify-between gap-3">
            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('wire-core::messages.density') }}</span>
            @include('wire-admin::partials.preferences', ['variant' => 'nav', 'only' => 'density'])
        </div>
    </div>

    @wireRenderHook('admin.sidebar.end')
</aside>
