<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Concerns;

/**
 * The attribute a related record is labelled by.
 *
 * One owner for the name every relation-backed surface uses: a relationship
 * field sets it as the second argument of `relationship()` (see
 * {@see HasRelationship}), a morph-to type has no relationship name and sets it
 * alone. Both read it back through {@see getTitleAttribute()}.
 */
trait HasTitleAttribute
{
    protected ?string $titleAttribute = null;

    /** Set the attribute of the related model that labels each record. */
    public function titleAttribute(?string $attribute): static
    {
        $this->titleAttribute = $attribute;

        return $this;
    }

    /** The attribute on the related model that labels each option. */
    public function getTitleAttribute(): ?string
    {
        return $this->titleAttribute;
    }
}
