{{-- The state markup of a TextInputColumn's cells — drawn ONCE per column,
     beside the rows, and copied into a cell's `data-cell-decor` slot by
     wireEditableCell::decorate() the first time that cell saves, succeeds or
     reports an error. Inside a <template> it is inert: no node in the page, no
     Alpine directive to initialise, until a cell asks for it.

     It also carries the input's error and success colours, which
     wireEditableCell::bindInput() puts on the input while either state is up.

     Variables: $panelId, $spinnerHtml, $checkHtml --}}
<template data-cell-decor-template="{{ $panelId }}"
          data-error-class="{{ \NyonCode\WireCore\Foundation\View\Palette::getFieldStateClasses() }}"
          data-success-class="{{ \NyonCode\WireCore\Foundation\View\Palette::getFieldStateClasses('success') }}">
    {{-- Saving spinner --}}
    <span x-show="saving" x-cloak class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
        {!! $spinnerHtml !!}
    </span>

    {{-- Success check --}}
    <span x-show="success" x-cloak x-transition class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
        {!! $checkHtml !!}
    </span>

    {{-- The error: plain text under the input, as wide as it and wrapping
         inside it — the cell is `whitespace-nowrap`, so `w-0` takes the text
         out of the column's intrinsic width and `min-w-full` gives the
         input's width back. On a card it is simply in the flow. In a table
         row that would move things: a cell is aligned to the middle of its
         row, so a row grown by one cell shifts every other cell's content
         down by half of it, and its own input up where the row was already
         taller. There it is laid out of the flow instead and the ROW makes
         the room, the same in every cell, so nothing in it moves — see
         `tables.partials.cell-error-styles` and `data-error-lines` on the
         cell root, which says how much room. --}}
    <p x-show="error" x-cloak x-text="error" x-ref="error"
       data-cell-error
       data-testid="table-editable-error"
       class="{{ \NyonCode\WireTable\Support\TableClasses::get('wt-cell-message') }} {{ \NyonCode\WireCore\Foundation\View\Palette::getStatusMessageClasses() }}"></p>
</template>
