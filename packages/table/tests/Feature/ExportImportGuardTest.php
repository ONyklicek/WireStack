<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use NyonCode\WireCore\Tests\Support\LegacyJobPayload;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Exceptions\ExportException;
use NyonCode\WireTable\Exceptions\ImportException;
use NyonCode\WireTable\Export\ExportAction;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Export\Jobs\RunExportJob;
use NyonCode\WireTable\Import\ImportAction;
use NyonCode\WireTable\Import\ImportColumn;
use NyonCode\WireTable\Import\Jobs\RunImportJob;
use NyonCode\WireTable\Import\TableImport;
use NyonCode\WireTable\Table;
use NyonCode\WireTable\Tests\Support\ServerSideCall;

ServerSideCall::register();

/*
 * Who may export or import, where the file goes, and as whom a queued run
 * works. The browser reaches exportTable() only; the queued seams are PHP's,
 * and every one of them answers to the action the table declares.
 */
class EigUser extends Authenticatable
{
    protected $table = 'eig_users';

    protected $guarded = [];

    public $timestamps = false;
}

class EigRow extends Model
{
    protected $table = 'eig_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class EigHost extends Component
{
    use WithTable;

    public static bool $allowExport = true;

    public static bool $allowImport = true;

    public function table(Table $table): Table
    {
        return $table
            // Scoped by who is asking — what a worker without the user gets wrong.
            ->query(EigRow::query()->where('owner_id', (int) Auth::id()))
            ->columns([TextColumn::make('name')])
            ->headerActions([
                ExportAction::makeExport()
                    ->formats([ExportFormat::Csv])
                    ->hidden(fn (): bool => ! static::$allowExport),
                ImportAction::makeImport()
                    ->importConfig(TableImport::make()->model(EigRow::class)->columns([
                        ImportColumn::make('name'),
                        ImportColumn::make('owner_id'),
                    ]))
                    ->authorizeUsing(fn ($user): bool => static::$allowImport && $user !== null),
            ]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

class EigScopedHost extends EigHost
{
    public int $teamId = 0;

    public function mount(int $teamId): void
    {
        $this->teamId = $teamId;
    }
}

beforeEach(function () {
    Schema::create('eig_users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email')->nullable();
        $t->string('password')->nullable();
        $t->rememberToken();
    });
    Schema::create('eig_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->unsignedBigInteger('owner_id');
    });

    config()->set('auth.providers.users.model', EigUser::class);

    EigUser::insert([['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Bob']]);
    EigRow::insert([
        ['name' => 'ada-row', 'owner_id' => 1],
        ['name' => 'bob-row', 'owner_id' => 2],
    ]);

    EigHost::$allowExport = true;
    EigHost::$allowImport = true;
    Storage::fake('local');
});

afterEach(function () {
    Schema::dropIfExists('eig_rows');
    Schema::dropIfExists('eig_users');
});

// ─── The download the browser asks for ───────────────────────────────────────

it('refuses a download the export action withholds', function () {
    EigHost::$allowExport = false;

    Livewire::actingAs(EigUser::find(1))
        ->test(EigHost::class)
        ->call('exportTable', 'csv')
        ->assertForbidden();
});

it('refuses a format the export action does not offer', function () {
    Livewire::actingAs(EigUser::find(1))
        ->test(EigHost::class)
        ->call('exportTable', 'pdf')
        ->assertForbidden();
});

it('answers an unknown format as a bad request, not a crash', function () {
    Livewire::actingAs(EigUser::find(1))
        ->test(EigHost::class)
        ->call('exportTable', 'exe')
        ->assertStatus(400);
});

it('downloads what the action allows', function () {
    Livewire::actingAs(EigUser::find(1))
        ->test(EigHost::class)
        ->call('exportTable', 'csv')
        ->assertFileDownloaded();
});

// ─── The queued export ───────────────────────────────────────────────────────

it('queues nothing the export action withholds', function () {
    Queue::fake();
    EigHost::$allowExport = false;

    Livewire::actingAs(EigUser::find(1))
        ->test(EigHost::class)
        ->callServerSide('queueTableExport', 'csv', 'local');

    Queue::assertNothingPushed();
});

it('runs the queued export as the user who asked for it', function () {
    Queue::fake();
    Auth::login(EigUser::find(2));

    Livewire::test(EigHost::class)->callServerSide('queueTableExport', 'csv', 'local');

    $job = null;
    Queue::assertPushed(RunExportJob::class, function (RunExportJob $pushed) use (&$job): bool {
        $job = $pushed;

        return true;
    });

    Auth::logout();
    unserialize(serialize($job))->handle();

    $csv = Storage::disk('local')->get(Storage::disk('local')->allFiles('exports')[0]);

    expect($csv)->toContain('bob-row')->not->toContain('ada-row');
});

it('writes each queued export to a file of its own', function () {
    $job = new RunExportJob(EigHost::class, 'csv', 'local');

    $job->handle();
    $job->handle();

    expect(Storage::disk('local')->allFiles('exports'))->toHaveCount(2);
});

it('refuses to run as a user who no longer exists', function () {
    $job = new RunExportJob(EigHost::class, 'csv', 'local', initiator: new QueuedInitiator(99, 'web'));

    expect(fn () => $job->handle())->toThrow(ExportException::class);
    expect(Storage::disk('local')->allFiles('exports'))->toBe([]);
});

it('refuses to queue a host it could not rebuild on the worker', function () {
    // mount(int $teamId) scopes the table; a worker mounting it blind would
    // export some other scope, or none.
    Queue::fake();

    expect(fn () => Livewire::actingAs(EigUser::find(1))
        ->test(EigScopedHost::class, ['teamId' => 5])
        ->callServerSide('queueTableExport', 'csv', 'local'))
        ->toThrow(ExportException::class);

    Queue::assertNothingPushed();
});

// ─── The queued import ───────────────────────────────────────────────────────

it('queues no import the import action withholds', function () {
    Queue::fake();
    EigHost::$allowImport = false;

    Livewire::actingAs(EigUser::find(1))
        ->test(EigHost::class)
        ->callServerSide('queueTableImport', 'imports/rows.csv', 'local');

    Queue::assertNothingPushed();
});

it('runs the queued import as the user who asked, so its authorization holds', function () {
    Queue::fake();
    Storage::disk('local')->put('imports/rows.csv', "name,owner_id\nimported,1\n");
    Auth::login(EigUser::find(1));

    Livewire::test(EigHost::class)->callServerSide('queueTableImport', 'imports/rows.csv', 'local');

    $job = null;
    Queue::assertPushed(RunImportJob::class, function (RunImportJob $pushed) use (&$job): bool {
        $job = $pushed;

        return true;
    });

    Auth::logout();
    unserialize(serialize($job))->handle();

    expect(EigRow::where('name', 'imported')->exists())->toBeTrue();
});

it('refuses to queue an import for a host it could not rebuild', function () {
    Queue::fake();

    expect(fn () => Livewire::actingAs(EigUser::find(1))
        ->test(EigScopedHost::class, ['teamId' => 5])
        ->callServerSide('queueTableImport', 'imports/rows.csv', 'local'))
        ->toThrow(ImportException::class);

    Queue::assertNothingPushed();
});

it('refuses to import as a user who no longer exists', function () {
    Storage::disk('local')->put('imports/rows.csv', "name,owner_id\nimported,1\n");

    $job = new RunImportJob(EigHost::class, 'imports/rows.csv', 'local', new QueuedInitiator(99, 'web'));

    expect(fn () => $job->handle())->toThrow(ImportException::class);
    expect(EigRow::where('name', 'imported')->exists())->toBeFalse();
});

it('does nothing, and signs nobody in, for a host the container does not build into a component', function () {
    // A class renamed or rebound since the job was queued: there is nothing to
    // run the export or the import on.
    app()->bind('eig-gone-host', fn () => 'not a component');

    (new RunExportJob('eig-gone-host', 'csv', 'local', initiator: new QueuedInitiator(99, 'web')))->handle();
    (new RunImportJob('eig-gone-host', 'imports/rows.csv', 'local', new QueuedInitiator(99, 'web')))->handle();

    expect(Auth::check())->toBeFalse();
});

it('still runs an export and an import queued before they carried an initiator', function () {
    // Jobs a release without the property left in a persistent queue: the
    // worker unserializes them without the constructor, and the property is unset.
    Storage::disk('local')->put('imports/rows.csv', "name,owner_id\nlegacy,1\n");

    LegacyJobPayload::without(new RunExportJob(EigHost::class, 'csv', 'local', initiator: new QueuedInitiator(1, 'web')))->handle();
    LegacyJobPayload::without(new RunImportJob(EigHost::class, 'imports/rows.csv', 'local', new QueuedInitiator(1, 'web')))->handle();

    expect(Storage::disk('local')->allFiles('exports'))->toHaveCount(1)
        ->and(Auth::check())->toBeFalse();
});
