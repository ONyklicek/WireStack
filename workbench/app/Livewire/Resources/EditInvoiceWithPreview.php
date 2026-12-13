<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Resources;

use NyonCode\WireCore\Actions\PreviewAction;
use Workbench\App\Models\Invoice;

/**
 * The invoice edit page with its record previewed — a section under the form,
 * and the same frame in a slide-over from the header. The URL is the workbench's
 * own fixture page, standing in for an application's frontend.
 */
class EditInvoiceWithPreview extends EditInvoice
{
    protected function headerActions(): array
    {
        return [
            ...parent::headerActions(),
            PreviewAction::make()->previewUrl(fn (Invoice $record): string => $this->invoicePreviewUrl($record)),
        ];
    }

    protected function previewUrl(mixed $record): ?string
    {
        return $record instanceof Invoice ? $this->invoicePreviewUrl($record) : null;
    }

    private function invoicePreviewUrl(Invoice $invoice): string
    {
        return url('previews/fixtures/invoice-frame/'.$invoice->getKey());
    }
}
