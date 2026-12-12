<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Setup\RoutesFile;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Export\ExportAction;
use NyonCode\WireTable\Export\ExportFormat;
use NyonCode\WireTable\Export\Jobs\RunExportJob;
use NyonCode\WireTable\Routing\ExportRoutes;
use NyonCode\WireTable\Table;

use function Livewire\store;

/*
 * How an export reaches the user, and who may ask for one.
 *
 * Before: every table answered `$wire.exportTable('csv')` whether or not it
 * offered an export, the file came back base64-encoded inside the Livewire
 * response together with the whole table rendered again (35–52 MB measured on
 * a 100–500 row page of a 60 000-row table), and nothing bounded how many rows
 * one request would write.
 */
class EdRow extends Model
{
    protected $table = 'ed_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class EdUser extends Authenticatable
{
    protected $table = 'ed_users';

    protected $guarded = [];

    public $timestamps = false;
}

/** Declares no ExportAction. */
class EdBareHost extends Component
{
    use WithTable;

    public static bool $exportable = false;

    public function table(Table $table): Table
    {
        return $table
            ->model(EdRow::class)
            ->exportable(static::$exportable)
            ->columns([TextColumn::make('name')]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

class EdHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table
            ->model(EdRow::class)
            ->columns([TextColumn::make('name')])
            ->headerActions([ExportAction::makeExport()->formats([ExportFormat::Csv])]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

class EdScopedHost extends EdHost
{
    public int $team = 0;

    public function mount(int $team): void
    {
        $this->team = $team;
    }
}

beforeEach(function () {
    Schema::create('ed_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
    Schema::create('ed_users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->rememberToken();
    });

    EdRow::insert([['name' => 'Ada'], ['name' => 'Bob'], ['name' => 'Cyd']]);
    EdBareHost::$exportable = false;
    config()->set('auth.providers.users.model', EdUser::class);
});

afterEach(function () {
    Schema::dropIfExists('ed_rows');
    Schema::dropIfExists('ed_users');
});

// ─── Who may export ──────────────────────────────────────────────────────────

it('refuses an export from a table that offers none', function () {
    Livewire::test(EdBareHost::class)
        ->call('exportTable', 'csv')
        ->assertForbidden();
});

it('lets a table without an ExportAction export when it says so', function () {
    EdBareHost::$exportable = true;

    Livewire::test(EdBareHost::class)
        ->call('exportTable', 'csv')
        ->assertFileDownloaded();
});

// ─── What comes back ─────────────────────────────────────────────────────────

it('does not render the table again to answer an export', function () {
    $component = Livewire::test(EdHost::class);
    $component->call('exportTable', 'csv');

    expect(store($component->instance())->get('skipRender'))->toBeTrue();
});

it('sends a browser to a streamed download instead of carrying the file in the response', function () {
    Route::middleware('web')->prefix('wire-exports')->group(fn () => Route::wire('exports'));

    $user = EdUser::create(['name' => 'Ada']);
    $this->actingAs($user);

    $component = Livewire::test(EdHost::class)->call('exportTable', 'csv');

    $url = $component->effects['redirect'] ?? null;

    expect($url)->toBeString()->toContain('/wire-exports/');

    $response = $this->get($url);
    $response->assertOk()->assertDownload();

    expect($response->streamedContent())->toContain('Ada')->toContain('Cyd');

    // One use, and only by the user it was made for.
    $this->get($url)->assertNotFound();
});

it('refuses a download link to anybody but the user it was made for', function () {
    Route::middleware('web')->prefix('wire-exports')->group(fn () => Route::wire('exports'));

    $this->actingAs(EdUser::create(['name' => 'Ada']));
    $url = Livewire::test(EdHost::class)->call('exportTable', 'csv')->effects['redirect'];

    $this->actingAs(EdUser::create(['name' => 'Bob']));
    $this->get($url)->assertNotFound();
});

// ─── How many rows one request writes ────────────────────────────────────────

it('queues an export too large for a download and says so', function () {
    Queue::fake();
    config()->set('wire-table.export.max_rows', 2);

    Livewire::test(EdHost::class)
        ->call('exportTable', 'csv')
        ->assertDispatched('table-notification', fn ($name, $params) => ($params['type'] ?? null) === 'info');

    Queue::assertPushed(RunExportJob::class);
});

it('refuses an export too large for a download from a host a worker cannot rebuild, and says why', function () {
    Queue::fake();
    config()->set('wire-table.export.max_rows', 2);

    Livewire::test(EdScopedHost::class, ['team' => 1])
        ->call('exportTable', 'csv')
        ->assertOk()
        ->assertDispatched('table-notification', fn ($name, $params) => ($params['type'] ?? null) === 'error'
            && str_contains($params['message'] ?? '', '3'));

    Queue::assertNothingPushed();
});

// ─── The queued export ───────────────────────────────────────────────────────

it('runs a queued export once, bounded, and tells the user when it fails', function () {
    $job = new RunExportJob(EdHost::class);

    expect($job->tries)->toBe(1)
        ->and($job->timeout)->toBeGreaterThan(0)
        ->and(method_exists($job, 'failed'))->toBeTrue();
});

it('is encrypted in the queue, and tells the user who asked when it fails', function () {
    config()->set('wire-core.notifications.default', 'session');
    Schema::create('wire_notifications', function (Blueprint $t) {
        $t->ulid('id')->primary();
        $t->string('type');
        $t->string('notifiable_type');
        $t->string('notifiable_id');
        $t->json('data');
        $t->timestamp('read_at')->nullable();
        $t->timestamps();
    });
    $user = EdUser::create(['name' => 'Ada']);

    $job = new RunExportJob(EdHost::class, initiator: new QueuedInitiator($user->getKey(), 'web'));
    $job->failed(new RuntimeException('disk full'));

    expect($job)->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and(DB::table('wire_notifications')->value('type'))->toBe('error');

    Schema::dropIfExists('wire_notifications');
});

it('refuses on the worker an export the user may no longer make', function () {
    Storage::fake('local');

    (new RunExportJob(EdBareHost::class))->handle();

    expect(Storage::disk('local')->allFiles())->toBe([]);
});

// ─── The route group ─────────────────────────────────────────────────────────

function edRoutesFile(string $contents): RoutesFile
{
    $path = sys_get_temp_dir().'/wire-export-routes-'.getmypid().'-'.uniqid().'.php';
    file_put_contents($path, $contents);
    register_shutdown_function(static fn () => @unlink($path));

    return new RoutesFile($path);
}

it('starts a config entry from the table\'s export prefix and middleware', function () {
    expect((new ExportRoutes)->defaults())->toBe(['prefix' => 'wire-exports', 'middleware' => ['web']])
        ->and((new ExportRoutes)->fixesNames())->toBeTrue()
        ->and(ExportRoutes::key())->toBe('exports');
});

it('places the export group itself only for an application that placed it nowhere', function () {
    config()->set('wire-table.export.route.automatic', true);

    config()->set('wire-core.routes.groups', []);
    ExportRoutes::placeByDefault(edRoutesFile("<?php\n"));
    expect(config('wire-core.routes.groups'))->toBe(['exports' => [ExportRoutes::AUTOMATIC => true]]);

    config()->set('wire-core.routes.groups', []);
    ExportRoutes::placeByDefault(edRoutesFile("<?php\nRoute::wire('exports');\n"));
    expect(config('wire-core.routes.groups'))->toBe([]);

    config()->set('wire-core.routes.groups', ['exports' => false]);
    ExportRoutes::placeByDefault(edRoutesFile("<?php\n"));
    expect(config('wire-core.routes.groups'))->toBe(['exports' => false]);

    config()->set('wire-core.routes.groups', []);
    config()->set('wire-table.export.route.automatic', false);
    ExportRoutes::placeByDefault(edRoutesFile("<?php\n"));
    expect(config('wire-core.routes.groups'))->toBe([]);
});

it('answers an unknown or used token with nothing', function () {
    Route::middleware('web')->prefix('wire-exports')->group(fn () => Route::wire('exports'));

    $this->get('/wire-exports/'.str_repeat('x', 40))->assertNotFound();
});

it('exports without a row limit when the limit is lifted', function () {
    config()->set('wire-table.export.max_rows', null);

    Livewire::test(EdHost::class)->call('exportTable', 'csv')->assertFileDownloaded();
});
