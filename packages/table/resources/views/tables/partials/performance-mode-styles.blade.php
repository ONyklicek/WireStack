{{-- Performance mode — Table::performanceMode(). Included by the data region
     only for a table that asks for it, and keyed to the attribute that table
     carries, so a table on the same page without it is untouched.

     What it is for: on a wide editable grid, moving the focus from one cell to
     the next cost a repaint of the whole table — the scroll region is one
     composited layer, a focus ring moving inside it has Chrome re-record
     everything painted there, and every CSS transition in the cells adds that
     repaint once per animation frame. 1.2 s per Tab at 500 rows of twenty
     inputs; the time is not in JavaScript, which runs a few ms.

     Two rules, measured against each other (verify-performance-mode.mjs):

       - each body row on a compositing layer of its own, so a change inside
         a row re-records that row: 1.2 s → under 0.1 s at 500 rows.
         `opacity`, NOT `transform`, although both are as fast: a transformed
         row becomes the containing block of everything positioned inside it,
         and under the collapsed table borders it changed how the row rules
         are painted beneath a pinned column. An opacity layer does neither,
         and at rest the table paints pixel for pixel what it paints without
         the mode. `contain` and `content-visibility` on the rows were measured
         too and save nothing beyond dropping the transitions: the cost is the
         layer, not layout. They would also cost the layout itself — a skipped
         row stops counting towards the automatic column widths, so the
         columns change width as the page scrolls.
       - nothing inside the table transitions. `!important` because Alpine's
         bare `x-transition` writes its timing into the style attribute, which
         only an important rule outranks; Alpine reads the computed duration,
         so with none it finishes at once rather than waiting on an event.
         What opens out of the table (a select's list, a row's dropdown, the
         row menu) is teleported to <body> and keeps its motion.

     A row on a layer is also a stacking context: nothing in it can be painted
     over the next row by z-index. Everything the framework opens from a row is
     teleported out of the table first, so nothing of its own is affected. --}}
@once
    <style>
        table[data-wire-performance-mode] > tbody > tr {
            will-change: opacity;
        }

        table[data-wire-performance-mode],
        table[data-wire-performance-mode] *,
        table[data-wire-performance-mode] *::before,
        table[data-wire-performance-mode] *::after {
            transition: none !important;
        }
    </style>
@endonce
