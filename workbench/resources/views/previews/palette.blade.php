<!doctype html>
<html lang="en" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Color palette</title>
    @vite(['resources/css/app.css'])
</head>
@php
    use NyonCode\WireCore\Actions\Action;

    // Every role and every hue the canonical resolvers render. The roles come
    // first: what `success`/`danger`/`warning`/`info` look like is whatever
    // `wire-core.colors` points them at, so they are rows of their own.
    $hues = [
        'primary', 'success', 'danger', 'warning', 'info', 'slate', 'gray', 'zinc', 'neutral', 'stone', 'red', 'orange',
        'amber', 'lime', 'emerald', 'teal', 'cyan', 'sky', 'blue', 'indigo', 'violet',
        'purple', 'fuchsia', 'pink', 'rose',
    ];
@endphp
<body class="bg-gray-100 p-8 dark:bg-gray-900">
<div data-preview-root class="mx-auto max-w-4xl rounded-2xl bg-white p-8 shadow-sm dark:bg-gray-800">
    <header class="mb-6">
        <h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Full Tailwind palette</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Every hue rendered through the canonical <code class="rounded bg-gray-100 px-1 dark:bg-gray-700 dark:text-gray-200">HasColor</code>
            resolvers — the same <code class="rounded bg-gray-100 px-1 dark:bg-gray-700 dark:text-gray-200">-&gt;color('…')</code> value now
            resolves on every surface, not just badges.
        </p>
    </header>

    <div class="overflow-x-auto">
        <table class="w-full border-collapse text-sm">
            <thead>
                <tr class="text-left text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <th class="py-2 pr-4 font-medium">color</th>
                    <th class="px-3 py-2 font-medium">solid</th>
                    <th class="px-3 py-2 font-medium">soft</th>
                    <th class="px-3 py-2 font-medium">badge</th>
                    <th class="px-3 py-2 font-medium">modal submit</th>
                    <th class="px-3 py-2 font-medium">footer action</th>
                    <th class="px-3 py-2 font-medium">alert</th>
                    <th class="px-3 py-2 font-medium">text</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach ($hues as $hue)
                    <tr>
                        <td class="py-2 pr-4 font-mono text-xs text-gray-600 dark:text-gray-300">{{ $hue }}</td>
                        <td class="px-3 py-2">
                            <span class="inline-block h-6 w-10 rounded {{ Action::getSolidBgClass($hue) }}"></span>
                        </td>
                        <td class="px-3 py-2">
                            <span class="inline-block h-6 w-10 rounded {{ Action::getSoftBgClass($hue) }}"></span>
                        </td>
                        <td class="px-3 py-2">
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ Action::getBadgeColorClasses($hue) }}">{{ $hue }}</span>
                        </td>
                        <td class="px-3 py-2">
                            {{-- A neutral action still gets a primary submit, on purpose. --}}
                            <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-white transition {{ Action::getModalSubmitButtonClasses($hue) }}">Submit</button>
                        </td>
                        <td class="px-3 py-2">
                            <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-semibold shadow-sm transition {{ Action::getModalFooterActionClasses($hue) }}">Footer</button>
                        </td>
                        <td class="px-3 py-2">
                            <span class="inline-block rounded-md border px-2 py-0.5 text-xs {{ Action::getAlertColorClasses($hue) }}">Note</span>
                        </td>
                        <td class="px-3 py-2">
                            <span class="font-medium {{ Action::getTextColorClasses($hue) }}">Sample</span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
