<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Core\Tenancy\Concerns\BelongsToTenant;
use NyonCode\WireCore\Core\Tenancy\CurrentTenant;
use NyonCode\WireCore\Core\Tenancy\Tenancy;
use NyonCode\WireCore\Exceptions\TenancyException;
use NyonCode\WireModuleMedia\Actions\StoreUpload;
use NyonCode\WireModuleMedia\Concerns\HasMedia;
use NyonCode\WireModuleMedia\Concerns\SyncsMediaUsage;
use NyonCode\WireModuleMedia\Forms\MediaField;
use NyonCode\WireModuleMedia\Livewire\MediaManager;
use NyonCode\WireModuleMedia\Livewire\MediaPicker;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Models\MediaFolder;
use NyonCode\WireModuleMedia\Pages\CreateMedia;
use NyonCode\WireModuleMedia\Support\MediaTenancy;
use NyonCode\WirePanels\Concerns\InteractsWithTenants;
use NyonCode\WirePanels\Contracts\HasTenants;

/*
 * One company's files are not another's.
 *
 * With `wire-core.tenancy` on, every way into the library — the screen, the
 * picker, the upload that hands back a file it already holds, the form field,
 * the record that keeps a list of files, the route that streams one, its
 * thumbnails, the queue and the console — answers for the current company
 * only. An application without tenancy is untouched: no column is read, no
 * schema is asked about, and every file is everybody's as it always was.
 */
class MtCompany extends Model
{
    protected $table = 'mt_companies';

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected $guarded = [];

    public $timestamps = false;
}

class MtUser extends Authenticatable implements HasTenants
{
    use InteractsWithTenants;

    protected $table = 'mt_users';

    protected $guarded = [];

    public $timestamps = false;
}

class MtScopedPost extends Model
{
    use BelongsToTenant;
    use HasMedia;
    use SyncsMediaUsage;

    protected $table = 'mt_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<int, string> */
    protected array $mediaContent = ['body'];
}

class MtLoosePost extends Model
{
    use HasMedia;
    use SyncsMediaUsage;

    protected $table = 'mt_loose_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<int, string> */
    protected array $mediaContent = ['body'];
}

class MtPost extends Model
{
    use HasMedia;
    use SyncsMediaUsage;

    protected $table = 'mt_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<int, string> */
    protected array $mediaContent = ['body'];
}

/** A page with one media field on it, the way a resource form renders one. */
class MtFieldHost extends Component
{
    /** @var array<string, mixed> */
    public array $data = ['gallery' => []];

    public function render(): string
    {
        return <<<'BLADE'
            <div>{!! \NyonCode\WireForms\Forms\Form::make()->statePath('data')->schema([\NyonCode\WireModuleMedia\Forms\MediaField::make('gallery')])->toHtml() !!}</div>
            BLADE;
    }
}

function mtMigrate(bool $withTenantColumn = true): void
{
    foreach (glob(__DIR__.'/../../database/migrations/*.php') ?: [] as $migration) {
        if (! $withTenantColumn && str_contains($migration, 'add_tenant')) {
            continue;
        }

        (include $migration)->up();
    }
}

/** A stored file of the given company, written past the scope the way another company's request would have. */
function mtFile(MtCompany $company, string $name = 'photo.png', string $bytes = 'pixels'): Media
{
    Storage::disk('public')->put('media/'.$name, $bytes);

    return Media::query()->create([
        'tenant_id' => $company->id,
        'disk' => 'public',
        'path' => 'media/'.$name,
        'name' => $name,
        'mime_type' => 'image/png',
        'size' => strlen($bytes),
        'checksum' => hash('sha256', $bytes),
    ]);
}

function mtEnter(MtCompany $company): void
{
    app(CurrentTenant::class)->enter($company);
}

beforeEach(function () {
    Storage::fake('public');

    config()->set('wire-core.tenancy.enabled', true);
    config()->set('wire-core.tenancy.model', MtCompany::class);

    Schema::create('mt_companies', function (Blueprint $t) {
        $t->id();
        $t->string('slug');
    });
    Schema::create('mt_users', function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
    });
    Schema::create('tenant_user', function (Blueprint $t) {
        $t->unsignedBigInteger('mt_user_id');
        $t->unsignedBigInteger('mt_company_id');
    });
    Schema::create('mt_posts', function (Blueprint $t) {
        $t->id();
        $t->text('body')->nullable();
        $t->unsignedBigInteger('tenant_id')->nullable();
    });

    mtMigrate();

    $this->acme = MtCompany::query()->create(['slug' => 'acme']);
    $this->globex = MtCompany::query()->create(['slug' => 'globex']);

    $this->ada = MtUser::query()->create(['name' => 'Ada']);
    $this->ada->tenants()->attach($this->acme);

    $this->acmeFile = mtFile($this->acme, 'acme.png', 'acme-bytes');
    $this->globexFile = mtFile($this->globex, 'globex.png', 'globex-bytes');

    $this->be($this->ada);
    mtEnter($this->acme);
});

afterEach(function () {
    app(CurrentTenant::class)->leave();
    config()->set('wire-core.tenancy.enabled', false);
});

/* ── The library, the picker and the field ───────────────────────────────── */

it('lists only the current company-s files in the library', function () {
    Livewire::test(MediaManager::class)
        ->assertSee('acme.png')
        ->assertDontSee('globex.png');
});

it('finds only the current company-s files when searching', function () {
    Livewire::test(MediaManager::class)
        ->set('search', 'png')
        ->assertSee('acme.png')
        ->assertDontSee('globex.png');
});

it('shows only the current company-s folders, and lets two companies use one name', function () {
    $mine = MediaFolder::createIn(null, 'Invoices');

    app(Tenancy::class)->runAs($this->globex, fn () => MediaFolder::createIn(null, 'Invoices'));

    expect(MediaFolder::query()->pluck('id')->all())->toBe([$mine->id])
        ->and(MediaFolder::acrossAllTenants()->where('path', 'Invoices')->count())->toBe(2)
        ->and($mine->tenant_id)->toBe($this->acme->id);
});

it('refuses another company-s file by key, to every action that opens one', function (string $method) {
    Livewire::test(MediaManager::class)->call($method, $this->globexFile->id)->assertNotFound();
})->with(['showDetail', 'openEditor', 'startRenaming']);

it('neither deletes nor moves another company-s file', function () {
    $folder = MediaFolder::createIn(null, 'Mine');

    Livewire::test(MediaManager::class)
        ->call('deleteOne', $this->globexFile->id)
        ->call('moveTo', $folder->id, $this->globexFile->id);

    $theirs = Media::acrossAllTenants()->find($this->globexFile->id);

    expect($theirs)->not->toBeNull()
        ->and($theirs?->folder_id)->toBeNull()
        ->and(Storage::disk('public')->exists('media/globex.png'))->toBeTrue();
});

it('hands nothing of another company-s back from the picker', function () {
    Livewire::test(MediaPicker::class)
        ->call('configurePicker', true)
        ->set('selected', [$this->globexFile->id, $this->acmeFile->id])
        ->call('confirmPick')
        ->assertDispatched('wire-media-picked', fn (string $event, array $params): bool => array_column($params['files'], 'id') === [$this->acmeFile->id]);
});

it('does not hand back another company-s copy of the same bytes on upload', function () {
    // The library refuses a second copy of a file it holds — within a company.
    // Across companies that refusal would hand over the other one's row.
    $upload = UploadedFile::fake()->createWithContent('mine.png', 'globex-bytes');

    $media = (new StoreUpload)($upload, null, $duplicate);

    expect($duplicate)->toBeFalse()
        ->and($media?->id)->not->toBe($this->globexFile->id)
        ->and($media?->tenant_id)->toBe($this->acme->id);
});

it('draws and saves only the current company-s files in a media field', function () {
    $field = MediaField::make('gallery')->multiple();
    $post = MtPost::query()->create(['body' => '']);

    expect(array_map(fn (Media $m) => $m->id, $field->getSelectedMedia([$this->globexFile->id, $this->acmeFile->id])))
        ->toBe([$this->acmeFile->id]);

    $field->saveAfterRecord($post, [$this->globexFile->id, $this->acmeFile->id]);

    expect(DB::table('wire_mediables')->pluck('media_id')->all())->toBe([$this->acmeFile->id]);
});

it('attaches nothing of another company-s to a record, by key or from content', function () {
    $post = MtPost::query()->create(['body' => '<img data-media-id="'.$this->globexFile->id.'">']);

    $post->attachMedia($this->globexFile->id);

    // The other company's file would otherwise list this post among its uses.
    expect(DB::table('wire_mediables')->count())->toBe(0);
});

it('attributes a new file to the current company, and refuses one with no company', function () {
    $media = (new StoreUpload)(UploadedFile::fake()->createWithContent('new.png', 'new-bytes'));

    expect($media?->tenant_id)->toBe($this->acme->id);

    app(CurrentTenant::class)->leave();
    $stored = Storage::disk('public')->allFiles('media');

    // Refused the way a bad file is — before a byte is written — rather than
    // thrown out of the attribution as a 500.
    expect(fn () => (new StoreUpload)(UploadedFile::fake()->createWithContent('orphan.png', 'orphan-bytes')))
        ->toThrow(ValidationException::class, __('wire-module-media::messages.no_tenant_upload'))
        ->and(Storage::disk('public')->allFiles('media'))->toBe($stored);
});

it('still refuses a folder with no company the way the model refuses one', function () {
    app(CurrentTenant::class)->leave();

    MediaFolder::createIn(null, 'Orphans');
})->throws(TenancyException::class);

/* ── Outside every tenant zone ───────────────────────────────────────────── */

it('says the library belongs to a tenant, instead of drawing it empty, outside every company', function (string $component) {
    app(CurrentTenant::class)->leave();

    Livewire::test($component)
        ->assertSeeHtml('data-testid="media-no-tenant"')
        ->assertSee(__('wire-module-media::messages.no_tenant_heading'))
        ->assertSee('WIRE_MEDIA_TENANCY=false')
        ->assertDontSeeHtml('data-testid="media-empty"')
        ->assertDontSee('acme.png');
})->with([
    // Keyed: a bare pair of class strings reads to Pest as a [class, method] callable.
    'the library' => [MediaManager::class],
    'the picker' => [MediaPicker::class],
]);

it('draws the library as it was inside a company', function () {
    Livewire::test(MediaManager::class)
        ->assertDontSeeHtml('data-testid="media-no-tenant"')
        ->assertSee('acme.png');
});

it('says so in a media field outside every company, in place of the button', function () {
    Livewire::test(MtFieldHost::class)
        ->assertSeeHtml('data-testid="media-field-open"')
        ->assertDontSeeHtml('data-testid="media-field-no-tenant"');

    app(CurrentTenant::class)->leave();

    Livewire::test(MtFieldHost::class)
        ->assertSeeHtml('data-testid="media-field-no-tenant"')
        ->assertSee(__('wire-module-media::messages.no_tenant_heading'))
        ->assertDontSeeHtml('data-testid="media-field-open"');

    expect(MediaField::make('gallery')->isMissingTenant())->toBeTrue();
});

it('refuses an upload outside every company as a refused file, not a server error', function () {
    app(CurrentTenant::class)->leave();

    Livewire::test(MediaManager::class)
        ->set('uploads', [UploadedFile::fake()->createWithContent('orphan.png', 'orphan-bytes')])
        ->assertOk()
        ->assertSet('tray.0.state', 'failed')
        ->assertSet('tray.0.reason', __('wire-module-media::messages.no_tenant_upload'));

    expect(Media::acrossAllTenants()->count())->toBe(2);
});

it('refuses the create page-s upload outside every company, before anything is stored', function () {
    app(CurrentTenant::class)->leave();
    config()->set('wire-module-media.route.enabled', false);
    $stored = Storage::disk('public')->allFiles();

    Livewire::test(CreateMedia::class)
        ->set('data.path', UploadedFile::fake()->createWithContent('orphan.png', 'orphan-bytes'))
        ->call('save')
        ->assertHasErrors('data.path')
        ->tap(fn ($page) => expect($page->errors()->first('data.path'))->toBe(__('wire-module-media::messages.no_tenant_upload')));

    expect(Media::acrossAllTenants()->count())->toBe(2)
        ->and(Storage::disk('public')->allFiles())->toBe($stored);
});

it('deletes nothing a forged path names when the create page refuses outside every company', function (string $path) {
    app(CurrentTenant::class)->leave();
    config()->set('wire-module-media.route.enabled', false);
    Storage::disk('public')->put('outside.txt', 'not the library-s');

    // The state is the client's to write: another company's stored file, and a
    // path that climbs out of the library's directory.
    Livewire::test(CreateMedia::class)
        ->set('data.path', $path)
        ->call('save')
        ->assertHasErrors('data.path');

    expect(Storage::disk('public')->exists('media/globex.png'))->toBeTrue()
        ->and(Storage::disk('public')->exists('outside.txt'))->toBeTrue()
        ->and(Media::acrossAllTenants()->count())->toBe(2);
})->with([
    'another company-s file' => ['media/globex.png'],
    'a path out of the directory' => ['media/../outside.txt'],
]);

it('takes only an upload from the create page, never a path the client wrote', function (string|array $path) {
    config()->set('wire-module-media.route.enabled', false);
    Storage::disk('public')->put('outside.txt', 'not the library-s');
    Storage::disk('public')->put('media/theirs.html', '<html></html>');

    // Inside a company, where the save would otherwise run: another company's
    // file, one the library already keeps (a duplicate of itself), a refused
    // type and a path out of the directory — each one used to be registered as
    // a row, or deleted by the refusal or the de-duplication that followed.
    Livewire::test(CreateMedia::class)
        ->set('data.path', $path)
        ->call('save')
        ->assertHasErrors('data.path');

    expect(Storage::disk('public')->allFiles())->toEqualCanonicalizing(['media/acme.png', 'media/globex.png', 'media/theirs.html', 'outside.txt'])
        ->and(Media::acrossAllTenants()->count())->toBe(2);
})->with([
    'another company-s file' => ['media/globex.png'],
    'a file the library keeps' => ['media/acme.png'],
    'a refused type' => ['media/theirs.html'],
    'a path out of the directory' => ['media/../outside.txt'],
    'as a list' => [['media/globex.png']],
]);

/** A create page holding one fresh upload, and that upload as the page holds it. */
function mtFreshUpload(string $name): array
{
    $page = Livewire::test(CreateMedia::class)->set('data.path', UploadedFile::fake()->createWithContent($name, $name.'-bytes'));
    $temp = $page->instance()->data['path'];

    return [$page, is_array($temp) ? reset($temp) : $temp];
}

it('refuses anything but one fresh upload on the create page, wherever a path hides in the state', function (Closure $state) {
    config()->set('wire-module-media.route.enabled', false);
    $files = Storage::disk('public')->allFiles();

    [$page, $upload] = mtFreshUpload('a.png');
    [, $second] = mtFreshUpload('b.png');

    // The field takes one file, and the state is the client's to write: a
    // fresh upload beside a forged path — first, last or keyed — and two
    // uploads are refused before the field stores anything, so no row points
    // at another company's file. Written straight onto the component, because
    // the testing client cannot send such a state; a browser can.
    $page->instance()->data['path'] = $state($upload, $second);

    expect(fn () => $page->instance()->save())->toThrow(ValidationException::class)
        ->and(Media::acrossAllTenants()->count())->toBe(2)
        ->and(Media::acrossAllTenants()->where('path', 'media/globex.png')->count())->toBe(1)
        ->and(Storage::disk('public')->allFiles())->toBe($files);
})->with([
    'an upload, then another company-s file' => [fn ($upload) => [$upload, 'media/globex.png']],
    'another company-s file, then an upload' => [fn ($upload) => ['media/globex.png', $upload]],
    'keyed, the path last' => [fn ($upload) => ['x' => $upload, 'y' => 'media/globex.png']],
    'two uploads' => [fn ($upload, $second) => [$upload, $second]],
    'a forged path alone' => [fn () => 'media/globex.png'],
]);

it('takes one fresh upload from the create page, beside an empty slot', function () {
    config()->set('wire-module-media.route.enabled', false);

    [$page, $upload] = mtFreshUpload('mine.png');
    $page->instance()->data['path'] = [$upload, null];

    $page->instance()->save();

    expect(Media::query()->count())->toBe(2)
        ->and(Media::query()->latest('id')->value('checksum'))->toBe(hash('sha256', 'mine.png-bytes'));
});

it('leaves an empty create page to its field-s own required rule', function () {
    Livewire::test(CreateMedia::class)
        ->call('save')
        ->assertHasErrors(['data.path' => 'required']);
});

it('leaves a path it did not store where it is, whatever it refuses', function () {
    Storage::disk('public')->put('media/theirs.html', '<html></html>');

    // Called with a path, as a caller of record() of its own would: a refused
    // type and a duplicate are refused or handed back, and the file stays.
    expect(fn () => (new StoreUpload)->record('public', 'media/theirs.html', 'theirs.html'))->toThrow(ValidationException::class);

    $existing = (new StoreUpload)->record('public', 'media/acme.png', 'again.png', null, $duplicate);

    expect($duplicate)->toBeTrue()
        ->and($existing->id)->toBe($this->acmeFile->id)
        ->and(Storage::disk('public')->exists('media/theirs.html'))->toBeTrue()
        ->and(Storage::disk('public')->exists('media/acme.png'))->toBeTrue();
});

it('refuses a stored path outside every company without touching it', function () {
    app(CurrentTenant::class)->leave();

    expect(fn () => (new StoreUpload)->record('public', 'media/globex.png', 'theirs.png'))
        ->toThrow(ValidationException::class)
        ->and(Storage::disk('public')->exists('media/globex.png'))->toBeTrue();
});

it('leaves a shared library usable outside every company', function () {
    config()->set('wire-module-media.tenancy', false);
    app(CurrentTenant::class)->leave();

    Livewire::test(MediaManager::class)
        ->assertDontSeeHtml('data-testid="media-no-tenant"')
        ->assertSee('acme.png')
        ->assertSee('globex.png');
});

/* ── The file route ──────────────────────────────────────────────────────── */

it('streams a file to a member of its company from outside any tenant zone', function () {
    // The route sits at /wire-media, outside the zone, so no company is entered
    // there: it finds the file's company and asks whether the user is in it.
    app(CurrentTenant::class)->leave();

    $this->get(route('wire-media.show', $this->acmeFile))->assertOk();
    $this->get(route('wire-media.download', $this->acmeFile))->assertOk();
});

it('answers 404 to anybody outside the file-s company, original and thumbnail alike', function (string $route, array $query) {
    app(CurrentTenant::class)->leave();

    $this->globexFile->update(['thumb_variants' => ['row' => 'media/globex.png']]);

    $this->get(route($route, ['media' => $this->globexFile->id, ...$query]))->assertNotFound();
})->with([
    'show' => ['wire-media.show', []],
    'download' => ['wire-media.download', []],
    'thumbnail' => ['wire-media.show', ['variant' => 'row']],
]);

it('answers 404 inside a company for another company-s file, even to somebody in both', function () {
    $this->ada->tenants()->attach($this->globex);

    // The request is in acme: the file is globex's, and acme's pages do not
    // serve it whoever is asking.
    $this->get(route('wire-media.show', $this->globexFile))->assertNotFound();
    $this->get(route('wire-media.show', $this->acmeFile))->assertOk();
});

it('answers 404 outside any company for a key no company has', function () {
    app(CurrentTenant::class)->leave();

    $this->get(route('wire-media.show', 999))->assertNotFound();
});

it('answers 404 for a file nobody has assigned to a company yet', function () {
    app(CurrentTenant::class)->leave();
    Media::acrossAllTenants()->whereKey($this->acmeFile->id)->update(['tenant_id' => null]);

    $this->get(route('wire-media.show', $this->acmeFile->id))->assertNotFound();
});

/* ── The queue and the console ───────────────────────────────────────────── */

it('makes a queued thumbnail in the company the upload happened in', function () {
    Schema::create('jobs', function (Blueprint $t) {
        $t->id();
        $t->string('queue')->index();
        $t->longText('payload');
        $t->unsignedTinyInteger('attempts');
        $t->unsignedInteger('reserved_at')->nullable();
        $t->unsignedInteger('available_at');
        $t->unsignedInteger('created_at');
    });
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database', ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90]);
    config()->set('queue.failed.driver', 'null');
    config()->set('wire-module-media.thumbnails.queue', true);

    $media = (new StoreUpload)(UploadedFile::fake()->image('queued.png', 40, 40));

    // What a worker starts every job with: nothing of the request.
    app(CurrentTenant::class)->leave();
    app()->forgetScopedInstances();

    Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true, '--tries' => 1]);

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(Media::acrossAllTenants()->find($media?->id)?->thumb_path)->not->toBeNull();
});

it('makes thumbnails for every company from the console, or for the ones named', function () {
    app(CurrentTenant::class)->leave();

    foreach (['acme' => $this->acme, 'globex' => $this->globex] as $slug => $company) {
        Storage::disk('public')->put("media/{$slug}-real.png", (string) UploadedFile::fake()->image('x.png', 30, 30)->getContent());
        Media::query()->create(['tenant_id' => $company->id, 'disk' => 'public', 'path' => "media/{$slug}-real.png", 'name' => "{$slug}-real.png", 'mime_type' => 'image/png']);
    }

    $this->artisan('wire-module-media:thumbnails', ['--tenant' => ['globex']])->assertSuccessful();

    $made = fn (string $name) => Media::acrossAllTenants()->where('name', $name)->value('thumb_path');

    expect($made('globex-real.png'))->not->toBeNull()
        ->and($made('acme-real.png'))->toBeNull();

    $this->artisan('wire-module-media:thumbnails')->assertSuccessful();

    expect($made('acme-real.png'))->not->toBeNull();
});

it('makes width copies on the queue from the console, in each file-s own company', function () {
    Schema::create('jobs', function (Blueprint $t) {
        $t->id();
        $t->string('queue')->index();
        $t->longText('payload');
        $t->unsignedTinyInteger('attempts');
        $t->unsignedInteger('reserved_at')->nullable();
        $t->unsignedInteger('available_at');
        $t->unsignedInteger('created_at');
    });
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database', ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90]);
    config()->set('queue.failed.driver', 'null');
    config()->set('wire-module-media.thumbnails.responsive.widths', [16]);

    app(CurrentTenant::class)->leave();
    Storage::disk('public')->put('media/globex-wide.png', (string) UploadedFile::fake()->image('x.png', 30, 20)->getContent());
    $file = Media::query()->create(['tenant_id' => $this->globex->id, 'disk' => 'public', 'path' => 'media/globex-wide.png', 'name' => 'globex-wide.png', 'mime_type' => 'image/png']);

    // Dispatched from no tenant, inside the one the command entered for it.
    $this->artisan('wire-module-media:thumbnails', ['--widths' => true, '--queue' => true, '--tenant' => ['globex']])->assertSuccessful();

    // One job per globex file — this one and the unreadable one every test
    // starts with — each carrying globex.
    expect(DB::table('jobs')->pluck('payload')->map(fn (string $payload) => json_decode($payload, true)['wireTenant']['key'] ?? null)->all())
        ->toBe([$this->globex->id, $this->globex->id]);

    app()->forgetScopedInstances();
    // One job a run: a long-running worker's exit checks carry state from
    // other tests in the same process, a single pass does not.
    foreach (range(1, 2) as $run) {
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1]);
    }

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(array_keys(Media::acrossAllTenants()->find($file->id)?->responsive_variants ?? []))->toBe([16]);
});

it('signs an address straight to the disk only for a file of the current company', function () {
    config()->set('filesystems.disks.vault', ['driver' => 'local', 'root' => storage_path('framework/testing/vault-tenancy')]);
    Storage::disk('vault')->buildTemporaryUrlsUsing(fn (string $path): string => 'https://signed.test/'.$path);
    config()->set('wire-module-media.urls.temporary', true);

    Media::acrossAllTenants()->update(['disk' => 'vault']);

    $acme = Media::query()->find($this->acmeFile->id);
    $globex = Media::acrossAllTenants()->find($this->globexFile->id);

    // A signed address is good for whoever holds it, so another company's file
    // — however it was loaded — gets the route, which asks again on every fetch.
    expect($acme?->url())->toStartWith('https://signed.test/')
        ->and($globex?->url())->toContain('/wire-media/')
        ->not->toContain('signed.test');

    // And from no company at all — a console, a worker — nothing is signed.
    app(CurrentTenant::class)->leave();

    expect($acme?->url())->toContain('/wire-media/');
});

/**
 * One post per company, each naming both companies' files — by key and by URL —
 * written past every scope, with no links yet.
 */
function mtPostsInBothCompanies(string $table, MtCompany $acme, MtCompany $globex, Media $acmeFile, Media $globexFile): void
{
    $body = '<img data-media-id="'.$acmeFile->id.'"><img data-media-id="'.$globexFile->id.'">'
        .'<img src="/storage/media/acme.png"><img src="/storage/media/globex.png">';

    DB::table($table)->insert([
        ['id' => 1, 'body' => $body, 'tenant_id' => $acme->id],
        ['id' => 2, 'body' => $body, 'tenant_id' => $globex->id],
    ]);
    DB::table('wire_mediables')->delete();
}

/** @return array<int, array<int, int>> media ids linked per post id */
function mtLinks(): array
{
    return DB::table('wire_mediables')->orderBy('media_id')->get()
        ->groupBy('mediable_id')
        ->map(fn ($rows) => $rows->pluck('media_id')->map(fn ($id) => (int) $id)->all())
        ->sortKeys()
        ->all();
}

it('links a record that is not tenant-scoped only to its own company-s files, in its own company-s pass', function () {
    // The host model has a tenant column and no scope: every pass would read
    // every post, and the last company's pass would win.
    app(CurrentTenant::class)->leave();
    mtPostsInBothCompanies('mt_posts', $this->acme, $this->globex, $this->acmeFile, $this->globexFile);

    $this->artisan('wire-module-media:usage', ['--model' => MtPost::class])->assertSuccessful();

    expect(mtLinks())->toBe([1 => [$this->acmeFile->id], 2 => [$this->globexFile->id]]);

    // Named: only that company's records are touched.
    DB::table('wire_mediables')->delete();
    $this->artisan('wire-module-media:usage', ['--model' => MtPost::class, '--tenant' => ['acme']])->assertSuccessful();

    expect(mtLinks())->toBe([1 => [$this->acmeFile->id]]);
});

it('links a tenant-scoped record only to its own company-s files', function () {
    app(CurrentTenant::class)->leave();
    mtPostsInBothCompanies('mt_posts', $this->acme, $this->globex, $this->acmeFile, $this->globexFile);

    $this->artisan('wire-module-media:usage', ['--model' => MtScopedPost::class])->assertSuccessful();

    expect(mtLinks())->toBe([1 => [$this->acmeFile->id], 2 => [$this->globexFile->id]]);
});

it('refuses a model whose records cannot be told apart by company', function () {
    app(CurrentTenant::class)->leave();
    Schema::create('mt_loose_posts', function (Blueprint $t) {
        $t->id();
        $t->text('body')->nullable();
    });
    DB::table('mt_loose_posts')->insert(['body' => '<img data-media-id="'.$this->globexFile->id.'">']);

    $this->artisan('wire-module-media:usage', ['--model' => MtLoosePost::class])
        ->expectsOutputToContain('cannot be matched to a tenant')
        ->assertFailed();

    expect(DB::table('wire_mediables')->count())->toBe(0);
});

it('clears a crop-s pointer to its original when the original is deleted outside any company', function () {
    $crop = Media::query()->create([
        'tenant_id' => $this->acme->id, 'disk' => 'public', 'path' => 'media/crop.png', 'name' => 'crop.png',
        'derived_from_id' => $this->acmeFile->id,
    ]);

    app(CurrentTenant::class)->leave();

    Media::acrossAllTenants()->find($this->acmeFile->id)?->delete();

    expect(Media::acrossAllTenants()->find($crop->id)?->derived_from_id)->toBeNull();
});

/* ── The switch, and an application without tenancy ──────────────────────── */

it('leaves an application without tenancy exactly as it was', function () {
    config()->set('wire-core.tenancy.enabled', false);

    $media = (new StoreUpload)(UploadedFile::fake()->createWithContent('plain.png', 'plain-bytes'));

    expect(app(MediaTenancy::class)->scoped())->toBeFalse()
        ->and(Media::query()->count())->toBe(3)
        ->and($media?->tenant_id)->toBeNull();

    Livewire::test(MediaManager::class)->assertSee('acme.png')->assertSee('globex.png');
});

it('never asks the schema when tenancy is off', function () {
    config()->set('wire-core.tenancy.enabled', false);

    DB::enableQueryLog();
    Media::query()->get();
    app(MediaTenancy::class)->scoped();

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'pragma') || str_contains($sql, 'information_schema')))->toBeEmpty();
});

it('scopes on auto only once the column is migrated', function () {
    Schema::drop('wire_mediables');
    Schema::drop('wire_media');
    Schema::drop('wire_media_folders');
    app()->forgetInstance(MediaTenancy::class);

    mtMigrate(withTenantColumn: false);
    Storage::disk('public')->put('media/old.png', 'old');
    Media::query()->create(['disk' => 'public', 'path' => 'media/old.png', 'name' => 'old.png']);

    // An installation that upgraded and has not run the migration yet: the
    // library works as it did, rather than failing on a column it lacks.
    expect(app(MediaTenancy::class)->scoped())->toBeFalse()
        ->and(Media::query()->count())->toBe(1);
});

it('shares one library across companies when the switch is off', function () {
    config()->set('wire-module-media.tenancy', false);

    expect(Media::query()->count())->toBe(2);

    $this->get(route('wire-media.show', $this->globexFile))->assertOk();
});

it('reads the switch the way the environment writes it', function (mixed $value, bool $scoped) {
    config()->set('wire-module-media.tenancy', $value);

    expect(app(MediaTenancy::class)->scoped())->toBe($scoped);
})->with([
    'auto, column present' => ['auto', true],
    'env 1' => ['1', true],
    'env 0' => ['0', false],
    'off' => [false, false],
]);
