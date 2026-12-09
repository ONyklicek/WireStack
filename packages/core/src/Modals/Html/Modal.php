<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Modals\Html;

use Illuminate\Contracts\Support\Htmlable;
use NyonCode\WireCore\Foundation\Support\ModalDefaults;
use NyonCode\WireCore\Modals\Support\ModalStyle;

/**
 * Htmlable modal dialog.
 *
 * The framework's Rule-5 way to render a modal without the
 * `<x-wire-modals::modal>` Blade component: build it in PHP and echo it with
 * `{{ $modal }}`. It implements {@see Htmlable} and owns exactly one Blade view
 * (Modal Best Practices Rule 5); the consumer-facing `<x-wire-modals::modal>`
 * tag stays available and renders the same shell + {@see ModalStyle}.
 *
 * Body / footer accept either a pre-rendered `string`/`Htmlable` (`body` /
 * `footer`) or a partial + data to `@include` (`bodyView` / `bodyData`,
 * `footerView` / `footerData`) — the latter lets a call site keep its existing
 * body/footer partial and pass the scope it needs.
 *
 * With no `wireModel` binding, an optional `openOn` window event opens the
 * modal purely client-side (`show` is plain Alpine state) — the seam for
 * JS-triggered surfaces such as the keyboard-shortcut help. `openOn` is only
 * honoured when `wireModel` is null; a Livewire-entangled modal keeps a single
 * owner of `show`.
 *
 * Lives in `Modals\Html\` — the Htmlable *render* objects — distinct from the
 * `Modals\Modal` *config* object (a `ModalContract`) and the
 * `Modals\View\ModalComponent` Blade component.
 */
final class Modal implements Htmlable
{
    /**
     * @param  array<string, mixed>  $bodyData
     * @param  array<string, mixed>  $footerData
     */
    public function __construct(
        public ?string $heading = null,
        public ?string $description = null,
        public ?string $width = null,
        public ?string $icon = null,
        public string $iconColor = 'gray',
        public ?string $maxHeight = null,
        public ?bool $closeOnClickAway = null,
        public ?bool $closeOnEscape = null,
        public ?bool $fullScreenOnMobile = null,
        public ?bool $slideOverOnMobile = null,
        public bool $stickyFooter = false,
        public bool $stickyHeader = false,
        public ?string $id = null,
        public ?string $closeAction = null,
        public ?string $breakpoint = null,
        public ?int $zIndex = null,
        public ?string $wireModel = null,
        public ?string $openOn = null,
        public string|Htmlable|null $body = null,
        public ?string $bodyView = null,
        public array $bodyData = [],
        public string|Htmlable|null $footer = null,
        public ?string $footerView = null,
        public array $footerData = [],
        // Last, so a positional caller is not shifted. See ModalClose.
        public ?string $closeIsland = null,
    ) {
        // Unset attributes follow config('wire-core.modals') — see ModalDefaults.
        $this->width ??= ModalDefaults::width();
        $this->closeOnClickAway ??= ModalDefaults::closeOnClickAway();
        $this->closeOnEscape ??= ModalDefaults::closeOnEscape();
    }

    public function toHtml(): string
    {
        return view('wire-core::modals.modal', [
            'style' => new ModalStyle(
                width: $this->width ?? ModalDefaults::width(),
                maxHeight: $this->maxHeight,
                fullScreenOnMobile: $this->fullScreenOnMobile,
                slideOverOnMobile: $this->slideOverOnMobile,
                iconColor: $this->iconColor,
                breakpoint: $this->breakpoint,
            ),
            'heading' => $this->heading,
            'description' => $this->description,
            'icon' => $this->icon,
            'maxHeight' => $this->maxHeight,
            'closeOnClickAway' => $this->closeOnClickAway,
            'closeOnEscape' => $this->closeOnEscape,
            'stickyFooter' => $this->stickyFooter,
            'stickyHeader' => $this->stickyHeader,
            'id' => $this->id,
            'closeAction' => $this->closeAction,
            'closeIsland' => $this->closeIsland,
            'zIndex' => $this->zIndex,
            'wireModel' => $this->wireModel,
            'openOn' => $this->openOn,
            'body' => $this->body instanceof Htmlable ? $this->body->toHtml() : $this->body,
            'bodyView' => $this->bodyView,
            'bodyData' => $this->bodyData,
            'footer' => $this->footer instanceof Htmlable ? $this->footer->toHtml() : $this->footer,
            'footerView' => $this->footerView,
            'footerData' => $this->footerData,
        ])->render();
    }

    public function __toString(): string
    {
        return $this->toHtml();
    }
}
