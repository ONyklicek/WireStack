<?php

declare(strict_types=1);

namespace NyonCode\WireTable\Export;

use Livewire\Component;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireCore\Core\Support\Trans;
use NyonCode\WireForms\Components\Radio;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Exceptions\ExportException;

/**
 * Header action that downloads the table as it is shown, in one of its
 * {@see formats()}.
 *
 * Clicking it asks which format, then hands the choice to
 * {@see WithTable::exportTable()} — the one download path, and the one that
 * checks the format against this action — and returns the file it produces, so
 * the download reaches the browser the way any action's returned file does.
 */
class ExportAction extends HeaderAction
{
    /** @var array<int, ExportFormat> */
    protected array $formats = [ExportFormat::Csv, ExportFormat::Excel, ExportFormat::Pdf];

    protected ?TableExport $exportConfig = null;

    public function __construct(string $name)
    {
        parent::__construct($name);

        // A closure, read when the modal opens: formats() is usually called
        // after the constructor, and the choice must offer what it ends up with.
        $this->form(fn (): array => [$this->formatField()])
            ->modalSubmitActionLabel(Trans::get('wire-table::messages.export_submit'))
            ->action(fn (Component $component, array $data = []): mixed => $this->download($component, $data));
    }

    public static function makeExport(): static
    {
        return static::make('export')
            ->label(Trans::get('wire-table::messages.export_label'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray');
    }

    /**
     * @param  array<int, ExportFormat>  $formats
     */
    public function formats(array $formats): static
    {
        $this->formats = $formats;

        return $this;
    }

    /**
     * @return array<int, ExportFormat>
     */
    public function getFormats(): array
    {
        return $this->formats;
    }

    public function exportConfig(TableExport $config): static
    {
        $this->exportConfig = $config;

        return $this;
    }

    public function getExportConfig(): TableExport
    {
        return $this->exportConfig ?? TableExport::make();
    }

    /**
     * Hand the picked format to the host's one download path, which also
     * refuses a format this action does not offer.
     *
     * @param  array<string, mixed>  $data
     */
    protected function download(Component $component, array $data): mixed
    {
        if (! method_exists($component, 'exportTable')) {
            throw ExportException::hostHasNoTable($component::class);
        }

        return $component->exportTable((string) ($data['format'] ?? $this->defaultFormat()->value));
    }

    /**
     * The modal's one field: the formats this action offers, the first chosen.
     */
    protected function formatField(): Radio
    {
        $options = [];

        foreach ($this->formats as $format) {
            $options[$format->value] = $format->label();
        }

        return Radio::make('format')
            ->label(Trans::get('wire-table::messages.export_format_label'))
            ->options($options)
            ->default($this->defaultFormat()->value)
            ->required();
    }

    /**
     * What the action downloads when nothing was picked — the first format it
     * offers, which is also what the modal starts on. An action with no modal
     * (`requiresConfirmation(false)`) downloads this straight away.
     */
    protected function defaultFormat(): ExportFormat
    {
        return array_values($this->formats)[0] ?? ExportFormat::Csv;
    }
}
