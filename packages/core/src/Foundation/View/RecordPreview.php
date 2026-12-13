<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\View;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use NyonCode\WireCore\Exceptions\RecordPreviewException;
use NyonCode\WireCore\Foundation\Enums\PreviewDevice;

/**
 * A record shown the way the application's own frontend draws it, in a frame:
 * `<x-wire::record-preview :url="$url" />`.
 *
 * The one renderer behind every preview surface — the tag in an application's
 * view, the `PreviewAction` slide-over and a panel page's preview section all
 * draw this view, so the frame, its sandbox and its switcher are decided once.
 * It is a Blade component for the tag and {@see Htmlable} for PHP:
 * `{{ new RecordPreview(url: $url) }}` renders the same view without the tag
 * registration (rendering rule 5).
 *
 * **The URL is the application's.** Nothing here builds one, signs one or knows
 * what route it lands on: an application with its own preview tokens passes the
 * signed URL it already makes, and the frame loads exactly that. A null URL
 * draws nothing.
 *
 * **The sandbox.** The page in the frame is the application's frontend, which
 * usually needs its scripts, so the default allows them — and leaves out
 * `allow-same-origin`. Together the two would let a same-origin page remove its
 * own sandbox and reach into the panel around it; without it the frame runs in
 * an opaque origin, so no script of the frame can touch the host and the host
 * cannot reach into the frame either. The price is that the framed page has no
 * cookies, no session and no `localStorage` — which is why a preview URL carries
 * its own token. `sandbox: null` drops the attribute (full trust), and any
 * other string is the token list as written.
 *
 * **Refresh after save.** `refreshOn` names the host component's methods whose
 * success reloads the frame — `save` by default, the method every panel form
 * page saves through. It listens through Livewire's own action interceptor, the
 * hook the unsaved-changes warning moves its baseline on, so a save that fails
 * validation reloads nothing. Outside a Livewire component it listens to
 * nothing.
 */
class RecordPreview extends Component implements Htmlable
{
    /** Scripts and links that open a new tab — never `allow-same-origin` beside them. */
    public const DEFAULT_SANDBOX = 'allow-scripts allow-popups allow-popups-to-escape-sandbox';

    /** @var list<PreviewDevice> the switcher's buttons, in order */
    public array $devices;

    /** The device the frame opens at. */
    public string $device;

    /** @var array<string, string> each device's CSS width, for the switcher */
    public array $widths;

    /** The width the frame is drawn at before the switcher runs. */
    public string $frameWidth;

    /** @var list<string> the host's methods whose success reloads the frame */
    public array $refreshOn;

    /** The frame's accessible name. */
    public string $title;

    /**
     * Not exposed to the view as variables: Blade hands a component's public
     * methods to its view, and these are the PHP surface, not template data.
     *
     * @var array<int, string>
     */
    protected $except = ['toHtml'];

    /**
     * @param  string|null  $url  the address the application built; null draws nothing
     * @param  array<int, string|PreviewDevice>  $devices  the switcher's devices; one draws no switcher
     * @param  string|PreviewDevice|null  $device  the device it opens at — default the first of `$devices`
     * @param  string|null  $sandbox  the frame's sandbox tokens; null drops the attribute
     * @param  string|array<int, string>|null  $refreshOn  the host's methods whose success reloads the frame
     */
    public function __construct(
        public ?string $url = null,
        array $devices = ['desktop', 'tablet', 'mobile'],
        string|PreviewDevice|null $device = null,
        public ?string $sandbox = self::DEFAULT_SANDBOX,
        public string $referrerPolicy = 'no-referrer',
        ?string $title = null,
        public string $height = '75vh',
        string|array|null $refreshOn = 'save',
        public bool $newTabLink = true,
    ) {
        $this->devices = array_values(array_map(
            static fn (string|PreviewDevice $name): PreviewDevice => PreviewDevice::tryResolve($name)
                ?? throw RecordPreviewException::unknownDevice($name),
            $devices,
        ));

        $initial = $device === null ? ($this->devices[0] ?? PreviewDevice::Desktop) : PreviewDevice::tryResolve($device);

        $initial ??= throw RecordPreviewException::unknownDevice($device);

        $this->device = $initial->value;
        $this->frameWidth = $initial->width();
        $this->widths = [];

        foreach ($this->devices as $option) {
            $this->widths[$option->value] = $option->width();
        }

        $this->refreshOn = array_values(array_filter((array) $refreshOn, static fn (string $method): bool => $method !== ''));
        $this->title = $title ?? (string) __('wire-core::messages.preview_title');
    }

    /** A preview with no URL draws nothing, not an empty frame. */
    public function shouldRender(): bool
    {
        return $this->url !== null && $this->url !== '';
    }

    public function render(): View
    {
        return view('wire-core::foundation.record-preview');
    }

    public function toHtml(): string
    {
        return ComponentRenderer::render($this);
    }
}
