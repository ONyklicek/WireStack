<?php

declare(strict_types=1);

namespace NyonCode\WirePanels\Resources\Concerns;

use NyonCode\WireCore\Foundation\View\RecordPreview;

/**
 * A record page's preview — the record as the application's frontend draws it,
 * in a frame under the form or the infolist.
 *
 * Off until the page names a URL; the URL is the application's, and nothing
 * here builds one:
 *
 *   protected function previewUrl(mixed $record): ?string
 *   {
 *       return URL::signedRoute('posts.preview', $record);
 *   }
 *
 * The frame is {@see RecordPreview}, the renderer the `PreviewAction` slide-over
 * draws too, and on an edit page it reloads after `save` succeeds — the page's
 * own method, heard through Livewire's action interceptor. Override
 * {@see RecordPreview()} to configure the frame itself: its devices, sandbox or
 * height.
 */
trait InteractsWithRecordPreview
{
    /**
     * The URL of this record's preview, or null for no preview section.
     *
     * @param  mixed  $record  the page's record — a model for the ordinary case
     */
    protected function previewUrl(mixed $record): ?string
    {
        return null;
    }

    /**
     * The preview drawn under the page's content, or null for none.
     *
     *   protected function recordPreview(mixed $record): ?RecordPreview
     *   {
     *       $url = $this->previewUrl($record);
     *
     *       return $url === null ? null : new RecordPreview(url: $url, devices: ['desktop', 'mobile']);
     *   }
     */
    protected function recordPreview(mixed $record): ?RecordPreview
    {
        $url = $record === null ? null : $this->previewUrl($record);

        return $url === null || $url === '' ? null : new RecordPreview(url: $url);
    }
}
