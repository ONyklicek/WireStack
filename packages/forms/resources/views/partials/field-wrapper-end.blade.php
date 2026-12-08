    @if($field->getHelperText())
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            {{ $field->getHelperText() }}
        </p>
    @endif

    @error($field->getStatePath())
        <p class="mt-1 text-xs {{ \NyonCode\WireCore\Foundation\View\Palette::getStatusMessageClasses() }}">{{ $message }}</p>
    @enderror
</div>
