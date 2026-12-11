<?php

declare(strict_types=1);

use NyonCode\WireCore\Foundation\Support\IslandRenderSkip;

it('ignores a surface that is not a Livewire component', function () {
    $surface = new stdClass;

    IslandRenderSkip::decline($surface, 'data-region');
    IslandRenderSkip::revoke($surface);

    expect($surface)->toEqual(new stdClass);
});
