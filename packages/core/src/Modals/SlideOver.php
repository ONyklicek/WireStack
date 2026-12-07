<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Modals;

use NyonCode\WireCore\Foundation\Concerns\HasModalProperties;
use NyonCode\WireCore\Foundation\Support\EvaluatesClosures;
use NyonCode\WireCore\Foundation\Support\ModalDefaults;
use NyonCode\WireCore\Modals\Concerns\HasFooterActions;
use NyonCode\WireCore\Modals\Concerns\HasModalIcon;
use NyonCode\WireCore\Modals\Contracts\ModalContract;

/**
 * Slide-over panel configuration.
 *
 * A panel that slides in from the right side of the screen.
 * Can be configured to only appear as a slide-over on mobile
 * while remaining a standard modal on desktop.
 *
 * Usage:
 *   SlideOver::make()
 *       ->heading('User Details')
 *       ->description('View and edit user information.')
 *       ->width('lg')
 *       ->position('right');
 *
 * @phpstan-consistent-constructor
 */
class SlideOver implements ModalContract
{
    use EvaluatesClosures;
    use HasFooterActions;
    use HasModalIcon;
    use HasModalProperties;

    protected string $position = 'right';

    protected bool $mobileOnly = false;

    /** A slide-over's own default: `wire-core.modals.slide_over_width`. */
    protected function configuredWidth(): string
    {
        return ModalDefaults::slideOverWidth();
    }

    public static function make(): static
    {
        return new static;
    }

    /**
     * Set slide-over position ('left' or 'right').
     */
    public function position(string $position): static
    {
        $this->position = $position;

        return $this;
    }

    /**
     * Only show as slide-over on mobile; regular modal on desktop.
     */
    public function mobileOnly(bool $mobileOnly = true): static
    {
        $this->mobileOnly = $mobileOnly;

        return $this;
    }

    public function getPosition(): string
    {
        return $this->position;
    }

    public function isMobileOnly(): bool
    {
        return $this->mobileOnly;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->getId(),
            'heading' => $this->getHeading(),
            'description' => $this->getDescription(),
            'icon' => $this->getIcon(),
            'iconColor' => $this->getIconColor(),
            'color' => $this->getColor(),
            'width' => $this->getWidth(),
            'maxHeight' => $this->getMaxHeight(),
            'closeOnClickAway' => $this->shouldCloseOnClickAway(),
            'closeOnEscape' => $this->shouldCloseOnEscape(),
            'submitLabel' => $this->getSubmitLabel(),
            'cancelLabel' => $this->getCancelLabel(),
            'position' => $this->getPosition(),
            'mobileOnly' => $this->isMobileOnly(),
            'stickyFooter' => $this->hasStickyFooter(),
            'stickyHeader' => $this->hasStickyHeader(),
        ];
    }
}
