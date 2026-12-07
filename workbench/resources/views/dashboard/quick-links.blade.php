<div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
    <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ $widget->getHeading() }}</h3>

    <ul class="mt-3 divide-y divide-gray-100 dark:divide-gray-700">
        @foreach ($links as $link)
            <li>
                <a href="{{ $link['url'] }}" class="flex items-center gap-3 py-2.5 text-sm font-medium text-gray-700 hover:text-gray-950 dark:text-gray-200 dark:hover:text-white">
                    <x-wire::icon :name="$link['icon']" size="h-5 w-5" class="text-gray-500 dark:text-gray-400" />
                    {{ $link['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</div>
