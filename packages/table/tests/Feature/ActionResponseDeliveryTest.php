<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\BulkAction;
use NyonCode\WireCore\Actions\HeaderAction;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Exceptions\ExportException;
use NyonCode\WireTable\Export\ExportAction;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Export\TableExport;
use NyonCode\WireTable\Table;
use Symfony\Component\HttpFoundation\RedirectResponse;

/*
 * A file an action returns reaches the browser, on every surface a table runs
 * an action from.
 *
 * Livewire sends a download only from the return value of the method the
 * browser called. Every one of these entry points used to return nothing, so a
 * callback's `response()->streamDownload()` was built, thrown away, and the
 * click did nothing at all — which is what the toolbar's Export button did.
 */

class ArdRow extends Model
{
    protected $table = 'ard_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class ArdHost extends Component
{
    use WithTable;

    public static bool $exportWithoutModal = false;

    public function table(Table $table): Table
    {
        $download = fn (string $name) => response()->streamDownload(function () use ($name): void {
            echo 'file:'.$name;
        }, $name.'.txt');

        $export = ExportAction::makeExport()
            ->formats([ExportFormat::Csv, ExportFormat::Excel])
            ->exportConfig(TableExport::make()->fileName('rows'));

        if (static::$exportWithoutModal) {
            $export->requiresConfirmation(false);
        }

        return $table
            ->model(ArdRow::class)
            ->columns([TextColumn::make('name')])
            ->headerActions([
                $export,
                HeaderAction::make('report')->action(fn () => $download('report')),
                HeaderAction::make('named')
                    ->form([TextInput::make('name')->required()])
                    ->action(fn (array $data) => $download($data['name'])),
                HeaderAction::make('away')->action(fn () => new RedirectResponse('/elsewhere')),
                HeaderAction::make('guardedReport')
                    ->before(fn (bool $confirmed, HeaderAction $action) => $confirmed ?: $action->halt()->heading('Sure?'))
                    ->action(fn () => $download('guarded-report')),
            ])
            ->actions([
                Action::make('receipt')->action(fn (ArdRow $record) => $download('receipt-'.$record->name)),
                Action::make('guarded')
                    ->before(function (bool $confirmed, Action $action): void {
                        if (! $confirmed) {
                            $action->halt()->heading('Sure?');
                        }
                    })
                    ->action(fn (ArdRow $record) => $download('guarded-'.$record->name)),
            ])
            ->bulkActions([
                BulkAction::make('bundle')->action(fn ($records) => $download('bundle-'.count($records))),
                BulkAction::make('guardedBundle')
                    ->before(fn (bool $confirmed, BulkAction $action) => $confirmed ?: $action->halt()->heading('Sure?'))
                    ->action(fn ($records) => $download('guarded-bundle-'.count($records))),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    ArdHost::$exportWithoutModal = false;

    Schema::create('ard_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    ArdRow::create(['id' => 1, 'name' => 'Ada']);
    ArdRow::create(['id' => 2, 'name' => 'Bob']);
});

afterEach(function () {
    Schema::dropIfExists('ard_rows');
});

it('downloads the file a header action returns', function () {
    Livewire::test(ArdHost::class)
        ->call('executeHeaderAction', 'report')
        ->assertFileDownloaded('report.txt', 'file:report');
});

it('downloads the file a row action returns', function () {
    Livewire::test(ArdHost::class)
        ->call('executeTableAction', '1', 'receipt')
        ->assertFileDownloaded('receipt-Ada.txt', 'file:receipt-Ada');
});

it('downloads the file a bulk action returns', function () {
    Livewire::test(ArdHost::class)
        ->call('selectAllRecords')
        ->call('executeBulkAction', 'bundle')
        ->assertFileDownloaded('bundle-2.txt');
});

it('downloads the file an action submitted from its modal returns', function () {
    Livewire::test(ArdHost::class)
        ->call('openHeaderActionModal', 'named')
        ->set('tableState.modal.actions.0.data.name', 'chosen')
        ->call('submitActionModal')
        ->assertHasNoErrors()
        ->assertFileDownloaded('chosen.txt', 'file:chosen');
});

it('downloads the file an action returns on the run a confirmed halt resumes', function () {
    Livewire::test(ArdHost::class)
        ->call('executeTableAction', '2', 'guarded')
        ->assertSet('tableState.modal.halt.show', true)
        ->assertNoFileDownloaded()
        ->call('submitHaltModal')
        ->assertFileDownloaded('guarded-Bob.txt');
});

it('downloads the file a halted header or bulk action returns once confirmed', function () {
    Livewire::test(ArdHost::class)
        ->call('executeHeaderAction', 'guardedReport')
        ->assertSet('tableState.modal.halt.show', true)
        ->call('submitHaltModal')
        ->assertFileDownloaded('guarded-report.txt');

    Livewire::test(ArdHost::class)
        ->call('selectAllRecords')
        ->call('executeBulkAction', 'guardedBundle')
        ->assertSet('tableState.modal.halt.show', true)
        ->call('submitHaltModal')
        ->assertFileDownloaded('guarded-bundle-2.txt');
});

it('downloads nothing when there is no halt to confirm', function () {
    Livewire::test(ArdHost::class)
        ->call('submitHaltModal')
        ->assertNoFileDownloaded();
});

it('follows a redirect response an action returns', function () {
    Livewire::test(ArdHost::class)
        ->call('executeHeaderAction', 'away')
        ->assertRedirect('/elsewhere')
        ->assertNoFileDownloaded();
});

it('downloads the table in the format picked in the export modal', function () {
    Livewire::test(ArdHost::class)
        ->call('openHeaderActionModal', 'export')
        ->assertSet('tableState.modal.actions.0.data.format', 'csv')
        ->set('tableState.modal.actions.0.data.format', 'xlsx')
        ->call('submitActionModal')
        ->assertFileDownloaded('rows.xlsx');
});

it('offers exactly the formats the export action declares', function () {
    $field = ExportAction::makeExport()
        ->formats([ExportFormat::Pdf, ExportFormat::Csv])
        ->getFormInstance()
        ->getSchema()[0];

    expect($field->getName())->toBe('format')
        ->and($field->getOptions())->toBe(['pdf' => 'PDF', 'csv' => 'CSV'])
        ->and($field->getDefault())->toBe('pdf');
});

it('downloads the first format straight away when the export asks nothing', function () {
    ArdHost::$exportWithoutModal = true;

    Livewire::test(ArdHost::class)
        ->call('executeHeaderAction', 'export')
        ->assertFileDownloaded('rows.csv');
});

it('says so when an export action runs on a component with no table', function () {
    $host = new class extends Component
    {
        public function render(): string
        {
            return '<div></div>';
        }
    };

    $callback = ExportAction::makeExport()->getActionCallback();

    expect(fn () => $callback($host, []))
        ->toThrow(ExportException::class, 'has no table to export');
});
