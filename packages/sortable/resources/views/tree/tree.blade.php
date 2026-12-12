{{-- A tree: nodes in levels, dragged up, down, in and out.

     One flat list, a node per <li> with its level — the ARIA tree pattern's
     `aria-level`/`aria-posinset`/`aria-setsize` form, and a single drag list,
     so a node dragged across levels never leaves its list and a morph matches
     every node by key. Only open nodes' children are here at all.

     The drag and the keyboard are wireSortableTree (the package bundle): a
     drop sends moveTreeNode(key, parent, position, seenParent), Shift+arrows
     send moveTreeNodeBy(key, step, seenParent). Plain arrows move the focus,
     Left/Right close and open. Everything drawn is resolved by
     WithTree::treeViewData().

     Variables: $nodes — list of [key, parent, depth, level, position, size,
     children, height, expanded, title, description, url]; $reorderable,
     $maxDepth, $label, $status. --}}
@include('wire-sortable::partials.scripts')

<div
    x-data="wireSortableTree({
        reorderable: @js($reorderable),
        maxDepth: @js($maxDepth),
        animation: @js((int) (config('wire-sortable.animation') ?? 150)),
    })"
    data-testid="tree" @wireEl('tree')
    class="flex flex-col gap-2"
>
    @if($nodes === [])
        <p class="rounded-lg border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">{{ __('wire-sortable::messages.tree_empty') }}</p>
    @else
        <p id="{{ $this->getId() }}-tree-hint" class="sr-only">{{ __('wire-sortable::messages.tree_hint') }}</p>

        <ul role="tree" aria-label="{{ $label }}" aria-describedby="{{ $this->getId() }}-tree-hint" data-tree-list class="flex flex-col gap-1.5">
            @foreach($nodes as $node)
                <li
                    wire:key="tree-node-{{ $node['key'] }}"
                    role="treeitem"
                    data-tree-node
                    data-key="{{ $node['key'] }}"
                    data-parent="{{ $node['parent'] }}"
                    data-depth="{{ $node['depth'] }}"
                    data-height="{{ $node['height'] }}"
                    data-testid="tree-node-{{ $node['key'] }}" @wireEl('tree-node')
                    aria-level="{{ $node['level'] }}"
                    aria-posinset="{{ $node['position'] }}"
                    aria-setsize="{{ $node['size'] }}"
                    @if($node['children'] > 0) aria-expanded="{{ $node['expanded'] ? 'true' : 'false' }}" @endif
                    @if($reorderable) aria-keyshortcuts="Shift+ArrowUp Shift+ArrowDown Shift+ArrowLeft Shift+ArrowRight" @endif
                    tabindex="{{ $loop->first ? '0' : '-1' }}"
                    class="wire-tree-node outline-none"
                    style="--wire-tree-depth: {{ $node['depth'] }}"
                >
                    <div class="wire-tree-row flex min-h-[2.75rem] items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-1.5 py-1.5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                        @if($reorderable)
                            <span data-tree-handle class="wire-sortable-handle shrink-0" title="{{ __('wire-sortable::messages.tree_drag') }}" aria-hidden="true">{!! icon('sortable-grip', '', '', '', ['width' => '16', 'height' => '16']) !!}</span>
                        @endif

                        @if($node['children'] > 0)
                            <button
                                type="button"
                                tabindex="-1"
                                wire:click="toggleTreeNode(@js($node['key']))"
                                data-tree-toggle @wireEl('tree-toggle')
                                aria-label="{{ $node['expanded'] ? __('wire-sortable::messages.tree_collapse') : __('wire-sortable::messages.tree_expand') }}"
                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                            >{!! icon('outline:chevron-right', 'w-4 h-4', $node['expanded'] ? 'rotate-90' : '') !!}</button>
                        @else
                            <span class="h-7 w-7 shrink-0" aria-hidden="true"></span>
                        @endif

                        <span class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2">
                            @if($node['url'])
                                <a href="{{ $node['url'] }}" tabindex="-1" @wireNavigate($node['url']) class="truncate text-sm font-medium text-gray-900 hover:underline dark:text-white">{{ $node['title'] }}</a>
                            @else
                                <span class="truncate text-sm font-medium text-gray-900 dark:text-white">{{ $node['title'] }}</span>
                            @endif

                            @if($node['description'])
                                <span class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $node['description'] }}</span>
                            @endif
                        </span>

                        @if($node['children'] > 0 && ! $node['expanded'])
                            <span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ trans_choice('wire-sortable::messages.tree_children', $node['children']) }}</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    <p role="status" data-testid="tree-status" @wireEl('tree-status') class="min-h-5 text-xs text-gray-500 dark:text-gray-400">{{ $status }}</p>
</div>
