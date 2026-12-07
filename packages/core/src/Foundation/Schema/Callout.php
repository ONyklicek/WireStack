<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Schema;

use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireCore\Foundation\Concerns\HasColor;
use NyonCode\WireCore\Foundation\Concerns\HasContent;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithCallout;

/**
 * Canonical callout — a soft, colored notice box with an optional heading, icon
 * and dismiss button. Body content comes from child components (schema) or a
 * plain string via {@see content()}.
 *
 * Shared vocabulary consumed by forms, infolists and the standalone
 * <x-wire::callout> tag. Color hues delegate to the canonical
 * {@see HasColor::getAlertColorClasses()} palette; markup lives in the shared
 * `wire-core::partials.callout` view. The forms Alert display field is the
 * field-style alias of this component, and both take their setters from
 * {@see InteractsWithCallout}.
 */
class Callout extends LayoutComponent
{
    use HasContent;
    use InteractsWithCallout;

    protected function viewName(): string
    {
        return 'wire-core::schema.callout';
    }
}
