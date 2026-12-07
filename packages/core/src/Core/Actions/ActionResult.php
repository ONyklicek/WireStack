<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Actions;

use Illuminate\Contracts\Support\Responsable;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Immutable result of action execution.
 */
final readonly class ActionResult
{
    /**
     * @param  bool  $success  Whether the action was successful
     * @param  string|null  $notification  Notification message to display
     * @param  string|null  $notificationType  Type of notification ('success'|'warning'|'error')
     * @param  string|null  $redirect  URL to redirect to after action
     * @param  bool  $halt  Whether to halt further pipeline processing
     * @param  array<string, mixed>  $data  Additional data returned by the action
     * @param  StreamedResponse|BinaryFileResponse|null  $download  A file for the browser to download
     */
    public function __construct(
        public bool $success,
        public ?string $notification = null,
        public ?string $notificationType = null,
        public ?string $redirect = null,
        public bool $halt = false,
        public array $data = [],
        public StreamedResponse|BinaryFileResponse|null $download = null,
    ) {}

    /**
     * Read what an action callback returned.
     *
     * The one place that decides what a callback's return value means, so every
     * surface that runs a callback — a row, a bulk selection, a header button, a
     * modal, the re-run after a halt — reads it the same way. A file response
     * becomes a download and a redirect response a redirect: the host hands the
     * first back to Livewire, which only ever looks at the return value of the
     * method the browser called, and follows the second. A `Responsable` is
     * turned into its response first. Anything else is a plain success.
     */
    public static function from(mixed $returned): self
    {
        if ($returned instanceof self) {
            return $returned;
        }

        if ($returned instanceof Responsable) {
            $returned = $returned->toResponse(request());
        }

        if ($returned instanceof RedirectResponse) {
            return self::redirect($returned->getTargetUrl());
        }

        if ($returned instanceof StreamedResponse || $returned instanceof BinaryFileResponse) {
            return self::download($returned);
        }

        return self::success();
    }

    /**
     * Create a result that hands the browser a file.
     */
    public static function download(StreamedResponse|BinaryFileResponse $response): self
    {
        return new self(success: true, download: $response);
    }

    /**
     * Create a successful result.
     *
     * @param  string|null  $notification  Optional success notification
     * @param  array<string, mixed>  $data  Additional data
     */
    public static function success(?string $notification = null, array $data = []): self
    {
        return new self(
            success: true,
            notification: $notification,
            notificationType: $notification !== null ? 'success' : null,
            data: $data,
        );
    }

    /**
     * Create a failure result.
     *
     * @param  string  $notification  Error notification message
     * @param  array<string, mixed>  $data  Additional data
     */
    public static function failure(string $notification, array $data = []): self
    {
        return new self(
            success: false,
            notification: $notification,
            notificationType: 'error',
            data: $data,
        );
    }

    /**
     * Create a redirect result.
     *
     * @param  string  $url  URL to redirect to
     * @param  string|null  $notification  Optional notification to show before redirect
     */
    public static function redirect(string $url, ?string $notification = null): self
    {
        return new self(
            success: true,
            notification: $notification,
            notificationType: $notification !== null ? 'success' : null,
            redirect: $url,
        );
    }

    /**
     * Create a halt result that stops pipeline processing.
     */
    public static function halt(): self
    {
        return new self(
            success: false,
            halt: true,
        );
    }

    /**
     * Determine if the result should trigger a redirect.
     */
    public function shouldRedirect(): bool
    {
        return $this->redirect !== null;
    }

    /**
     * Determine if the result should halt pipeline processing.
     */
    public function shouldHalt(): bool
    {
        return $this->halt;
    }

    /**
     * Determine if the action was successful.
     */
    public function isSuccess(): bool
    {
        return $this->success;
    }
}
