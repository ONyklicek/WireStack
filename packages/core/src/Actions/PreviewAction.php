<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Actions;

use Closure;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireCore\Foundation\Enums\PreviewDevice;
use NyonCode\WireCore\Foundation\View\RecordPreview;

/**
 * Opens a slide-over with the record as the application's frontend draws it.
 *
 *   PreviewAction::make()
 *       ->previewUrl(fn (Post $record) => URL::signedRoute('posts.preview', $record))
 *
 * The slide-over's body is {@see RecordPreview} — the same frame, sandbox and
 * device switcher as `<x-wire::record-preview>` — so this class only carries
 * the frame's settings to it and owns no markup. It runs nothing: the modal is
 * read-only, with a close button and no submit.
 *
 * **The URL is the application's.** A Closure is handed the record and returns
 * the URL, or null; a string is the same URL for every record, and is the only
 * form that resolves where there is no record (a list page's header). An action
 * whose URL resolves to null is not drawn — a preview of nothing is not a
 * button worth offering.
 *
 * On an edit page the frame reloads after the page's `save` succeeds, because
 * the slide-over is rendered by the page's own component; see `refreshOn()`.
 *
 * @phpstan-consistent-constructor
 */
class PreviewAction extends Action
{
    protected string|Closure|null $previewUrl = null;

    /** @var array<int, string|PreviewDevice> */
    protected array $previewDevices = ['desktop', 'tablet', 'mobile'];

    protected string|PreviewDevice|null $previewDevice = null;

    protected ?string $previewSandbox = RecordPreview::DEFAULT_SANDBOX;

    protected string $previewReferrerPolicy = 'no-referrer';

    protected string|Closure|null $previewTitle = null;

    protected string $previewHeight = '75vh';

    /** @var string|array<int, string>|null */
    protected string|array|null $previewRefreshOn = 'save';

    protected bool $previewNewTabLink = true;

    public function __construct(string $name = 'preview')
    {
        parent::__construct($name);

        $this->label(Trans::get('wire-core::actions.preview_label'))
            ->icon('computer-desktop')
            ->color('gray')
            ->slideOver()
            ->modalWidth('4xl')
            ->stickyHeader()
            ->modalCancelActionLabel(Trans::get('wire-core::actions.confirm_close'))
            ->modalContent(fn (mixed $record): ?RecordPreview => $this->getRecordPreview($record));
    }

    public static function make(string $name = 'preview'): static
    {
        return new static($name);
    }

    /** The URL the frame loads — a string, or `fn ($record): ?string`. The application's own, signed or not. */
    public function previewUrl(string|Closure|null $url): static
    {
        $this->previewUrl = $url;

        return $this;
    }

    /**
     * The switcher's devices, in order — `'desktop'`, `'tablet'`, `'mobile'` or
     * {@see PreviewDevice} cases. One device draws no switcher.
     *
     * @param  array<int, string|PreviewDevice>  $devices
     */
    public function devices(array $devices): static
    {
        $this->previewDevices = $devices;

        return $this;
    }

    /** The device the frame opens at — default the first of `devices()`. */
    public function defaultDevice(string|PreviewDevice|null $device): static
    {
        $this->previewDevice = $device;

        return $this;
    }

    /**
     * The frame's sandbox tokens. Default: scripts and new-tab links, without
     * `allow-same-origin`. Null drops the attribute — the frame is fully trusted.
     */
    public function sandbox(?string $tokens): static
    {
        $this->previewSandbox = $tokens;

        return $this;
    }

    /** The frame's `referrerpolicy` — default `no-referrer`. */
    public function referrerPolicy(string $policy): static
    {
        $this->previewReferrerPolicy = $policy;

        return $this;
    }

    /** The frame's accessible name — a string, or `fn ($record): string`. Default "Record preview". */
    public function frameTitle(string|Closure|null $title): static
    {
        $this->previewTitle = $title;

        return $this;
    }

    /** The frame's CSS height — default `75vh`. */
    public function frameHeight(string $height): static
    {
        $this->previewHeight = $height;

        return $this;
    }

    /**
     * The host component's methods whose success reloads the frame — default
     * `save`. Null (or an empty list) reloads only on the button.
     *
     * @param  string|array<int, string>|null  $methods
     */
    public function refreshOn(string|array|null $methods): static
    {
        $this->previewRefreshOn = $methods;

        return $this;
    }

    /** Whether the toolbar links to the preview in a new tab — default on. */
    public function newTabLink(bool $condition = true): static
    {
        $this->previewNewTabLink = $condition;

        return $this;
    }

    /**
     * The URL for one record, or null. A Closure is asked only about a record:
     * without one there is nothing to hand it.
     */
    public function getPreviewUrl(mixed $record = null): ?string
    {
        if ($this->previewUrl instanceof Closure) {
            if ($record === null) {
                return null;
            }

            $url = ($this->previewUrl)($record);

            return is_string($url) && $url !== '' ? $url : null;
        }

        return $this->previewUrl !== '' ? $this->previewUrl : null;
    }

    /** The frame for one record, or null when it has no URL. */
    public function getRecordPreview(mixed $record = null): ?RecordPreview
    {
        $url = $this->getPreviewUrl($record);

        if ($url === null) {
            return null;
        }

        $title = $this->previewTitle instanceof Closure ? ($this->previewTitle)($record) : $this->previewTitle;

        return new RecordPreview(
            url: $url,
            devices: $this->previewDevices,
            device: $this->previewDevice,
            sandbox: $this->previewSandbox,
            referrerPolicy: $this->previewReferrerPolicy,
            title: is_string($title) ? $title : null,
            height: $this->previewHeight,
            refreshOn: $this->previewRefreshOn,
            newTabLink: $this->previewNewTabLink,
        );
    }

    /**
     * The slide-over is headed by the action's label unless a heading was set:
     * the modal default is a confirmation's "Confirm action", and this asks
     * nothing.
     */
    public function getModalHeading(mixed $context = null): string
    {
        if ($this->modalHeading === null && $this->modalHeadingCallback === null) {
            return $this->getLabel($context);
        }

        return parent::getModalHeading($context);
    }

    /** Hidden by its own rules, and wherever there is nothing to preview. */
    public function isHidden(mixed $context = null): bool
    {
        return parent::isHidden($context) || $this->getPreviewUrl($context) === null;
    }
}
