{{-- Room for an editable cell's validation message, made by the ROW.

     The message of a table cell is laid under its input, out of the flow, and
     the row grows by the message's height in EVERY cell at once: a spacer
     behind each cell's content. A cell is aligned to the middle of its row, so
     growing one cell alone shifts every other cell's content down by half of
     what was added — the neighbouring inputs jump — and where the row was
     already taller than the cell, the input above the message moves up, under
     the caret. With the same amount added to all of them, every cell keeps its
     offset and only the row's bottom edge moves.

     The row learns about the message from `data-row-error-lines` on the `<tr>`,
     the longest message of its cells: the cell measures it (`measureError()` in
     wireEditableCell) and core's `editable/error-room.js` writes it on the row,
     again after every morph, which takes an attribute the server did not render
     away. A line count, because a selector cannot carry a height. A line is the
     message's `text-xs` line (1rem) and the quarter is its `mt-1`; with two
     messages in one row the longer one wins.

     Not `tr:has([data-error-lines])`, which it used to be: `:has()` anchors are
     re-checked together, so with any `:has()` rule of an application's own each
     DOM insertion and inline-style change re-evaluated it for every row — 25-30 ms
     of style recalculation per `x-show` or animation frame on a 104-row page. --}}
@once
    <style>
        td [data-cell-error] {
            position: absolute;
            inset-inline: 0;
            top: 100%;
        }

        tr[data-row-error-lines] > td::after {
            content: '';
            display: block;
            height: 1.25rem;
        }

        tr[data-row-error-lines="2"] > td::after { height: 2.25rem; }
        tr[data-row-error-lines="3"] > td::after { height: 3.25rem; }
        tr[data-row-error-lines="4"] > td::after { height: 4.25rem; }
        tr[data-row-error-lines="5"] > td::after { height: 5.25rem; }
        tr[data-row-error-lines="6"] > td::after { height: 6.25rem; }
    </style>
@endonce
