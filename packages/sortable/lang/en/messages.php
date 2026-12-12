<?php

declare(strict_types=1);

return [
    'reorder' => 'Reorder',
    'done_reordering' => 'Done reordering',
    'move_row' => 'Move row (arrow keys)',
    'tree' => 'Tree',
    'tree_hint' => 'Arrow keys move between items, Left and Right close and open them. Shift with the arrow keys moves the focused item: up, down, into the item above, out of its parent.',
    'tree_drag' => 'Drag to move',
    'tree_expand' => 'Expand',
    'tree_collapse' => 'Collapse',
    'tree_children' => '{1} :count item inside|[2,*] :count items inside',
    'tree_empty' => 'Nothing here yet.',
    'tree_moved' => ':title moved under :parent.',
    'tree_moved_root' => ':title moved to the top level.',
    'tree_refused_cycle' => 'An item cannot move inside itself.',
    'tree_refused_depth' => 'That would make the tree deeper than :levels levels.',
    'tree_refused_stale' => 'Someone changed the tree in the meantime. It has been reloaded.',
    'tree_refused_outside' => 'That item is no longer in the tree.',
    'tree_refused_forbidden' => 'You cannot move this item.',
];
