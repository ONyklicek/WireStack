<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Columns;

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Foundation\Concerns\InteractsWithBooleanState;
use NyonCode\WireCore\Foundation\Icons\IconManager;

class BooleanColumn extends Column
{
    // trueIcon()/falseIcon()/trueColor()/falseColor() come from InteractsWithBooleanState,
    // the setters IconColumn and IconEntry share; this column always renders by truthiness.
    use InteractsWithBooleanState;

    protected ?string $trueLabel = null;

    protected ?string $falseLabel = null;

    /** Set tooltip labels for the true and false states. */
    public function labels(?string $trueLabel, ?string $falseLabel): static
    {
        $this->trueLabel = $trueLabel;
        $this->falseLabel = $falseLabel;

        return $this;
    }

    public function renderCell(Model $record): string
    {
        if (! $this->canView() || ! $this->isVisibleForRecord($record)) {
            return '';
        }

        $state = (bool) $this->getState($record);
        $icon = $state ? $this->trueIcon : $this->falseIcon;
        $color = $state ? $this->trueColor : $this->falseColor;
        $label = $state ? $this->trueLabel : $this->falseLabel;

        // §7: only two states (true/false) → memoise the view render by its data so
        // the whole column renders at most twice, not once per row.
        return $this->renderViewCached('tables.columns.boolean', [
            'colorClass' => self::getTextColorClasses($color),
            'iconHtml' => app(IconManager::class)->render($icon, 'w-5 h-5'),
            'label' => $label,
        ]);
    }
}
