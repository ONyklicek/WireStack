<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Modals\Html;

use Illuminate\Contracts\Support\Htmlable;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Foundation\Support\ModalDefaults;
use NyonCode\WireCore\Modals\Support\ConfirmationStyle;

/**
 * Htmlable confirmation dialog.
 *
 * The framework's Rule-5 way to render a confirmation without the
 * `<x-wire-modals::confirmation>` Blade component: build it in PHP and echo it
 * with `{{ $confirmation }}`. It implements {@see Htmlable} and owns exactly one
 * Blade view (Modal Best Practices Rule 5), so the modal is a first-class value
 * object — no `<x-*>` dependency in the framework's own render paths. The
 * consumer-facing `<x-wire-modals::confirmation>` tag stays available and renders
 * the same shell + {@see ConfirmationStyle}.
 *
 * With no `wireModel` binding, an optional `openOn` window event opens the
 * dialog purely client-side (`show` is plain Alpine state). `openOn` is only
 * honoured when `wireModel` is null.
 *
 * Lives in `Modals\Html\` — the Htmlable *render* objects — distinct from the
 * `Modals\*` modal *config* objects (`Modals\Modal`, a `ModalContract`) and the
 * `Modals\View\*Component` Blade components.
 */
final class Confirmation implements Htmlable
{
    public function __construct(
        public ?string $heading = null,
        public ?string $description = null,
        public ?string $width = null,
        public ?string $icon = null,
        public string $iconColor = 'warning',
        public ?string $submitLabel = null,
        public ?string $cancelLabel = null,
        public ?string $color = null,
        public bool $isDanger = false,
        public bool $isInformative = false,
        public ?bool $closeOnClickAway = null,
        public ?bool $closeOnEscape = null,
        /** A CSS length capping the body block, which then scrolls on its own. */
        public ?string $maxHeight = null,
        public ?bool $fullScreenOnMobile = null,
        public ?bool $slideOverOnMobile = null,
        public ?string $breakpoint = null,
        public ?string $id = null,
        public ?string $closeAction = null,
        public ?int $zIndex = null,
        public ?string $wireModel = null,
        public ?string $openOn = null,
        public ?string $wireClick = null,
        public string|Htmlable|null $body = null,
        /** @var array<int, array<string, mixed>> Additional footer actions (Action API). */
        public array $footerActions = [],
        // Last, so a positional caller is not shifted. See ModalClose.
        public ?string $closeIsland = null,
    ) {
        // Unset attributes follow config('wire-core.modals') — see ModalDefaults.
        $this->width ??= ModalDefaults::width();
        $this->closeOnClickAway ??= ModalDefaults::closeOnClickAway();
        $this->closeOnEscape ??= ModalDefaults::closeOnEscape();

        $this->submitLabel ??= Trans::get('wire-core::actions.confirm_submit');
        $this->cancelLabel ??= Trans::get('wire-core::actions.confirm_cancel');

        if ($this->isDanger && $this->color === null) {
            $this->color = 'danger';
        }
    }

    public function toHtml(): string
    {
        return view('wire-core::modals.confirmation', [
            'style' => new ConfirmationStyle(
                width: $this->width ?? ModalDefaults::width(),
                iconColor: $this->iconColor,
                color: $this->color,
                fullScreenOnMobile: $this->fullScreenOnMobile,
                slideOverOnMobile: $this->slideOverOnMobile,
                breakpoint: $this->breakpoint,
            ),
            'heading' => $this->heading,
            'description' => $this->description,
            'icon' => $this->icon,
            'isInformative' => $this->isInformative,
            'submitLabel' => $this->submitLabel,
            'cancelLabel' => $this->cancelLabel,
            'closeOnClickAway' => $this->closeOnClickAway,
            'closeOnEscape' => $this->closeOnEscape,
            'maxHeight' => $this->maxHeight,
            'id' => $this->id,
            'closeAction' => $this->closeAction,
            'closeIsland' => $this->closeIsland,
            'zIndex' => $this->zIndex,
            'wireModel' => $this->wireModel,
            'openOn' => $this->openOn,
            'wireClick' => $this->wireClick,
            'body' => $this->body instanceof Htmlable ? $this->body->toHtml() : $this->body,
            'footerActions' => $this->footerActions,
        ])->render();
    }

    public function __toString(): string
    {
        return $this->toHtml();
    }
}
