<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Core\Tenancy\Concerns\BelongsToTenant;
use NyonCode\WireModuleMedia\Actions\AssignTenants;
use NyonCode\WireModuleMedia\Enums\TenantAssignment;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Support\AssignedTenant;

/*
 * The files and folders that were in the library before the tenant migration
 * have no tenant, and a scoped library hides them from every tenant.
 * `wire-module-media:assign-tenant` gives them one: by the records they are
 * attached to, then by `--tenant` — and never picks one for a file several
 * tenants' records use.
 */
class AtCompany extends Model
{
    protected $table = 'at_companies';

    protected $guarded = [];

    public $timestamps = false;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}

/** A tenant-owned record that holds files. */
class AtPost extends Model
{
    use BelongsToTenant;

    protected $table = 'at_posts';

    protected $guarded = [];

    public $timestamps = false;
}

/** A tenant-owned record keyed by a ULID. */
class AtUlidPost extends Model
{
    use BelongsToTenant;
    use HasUlids;

    protected $table = 'at_ulid_posts';

    protected $guarded = [];

    public $timestamps = false;
}

/** A record every tenant shares: it has no tenant column, so it has no say. */
class AtPage extends Model
{
    protected $table = 'at_pages';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    config()->set('wire-core.tenancy.enabled', true);
    config()->set('wire-core.tenancy.model', AtCompany::class);

    Schema::create('at_companies', function (Blueprint $t) {
        $t->id();
        $t->string('slug');
    });
    Schema::create('at_posts', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('tenant_id')->nullable();
    });
    Schema::create('at_pages', function (Blueprint $t) {
        $t->id();
    });

    foreach (glob(__DIR__.'/../../database/migrations/*.php') ?: [] as $migration) {
        (include $migration)->up();
    }

    $this->acme = AtCompany::query()->create(['slug' => 'acme']);
    $this->globex = AtCompany::query()->create(['slug' => 'globex']);
});

afterEach(function () {
    config()->set('wire-core.tenancy.enabled', false);
});

/** A file from before the migration: no tenant, written past the attribution. */
function atFile(string $name, ?int $folder = null, ?int $tenant = null): int
{
    return (int) DB::table('wire_media')->insertGetId([
        'disk' => 'public', 'path' => 'media/'.$name, 'name' => $name, 'folder_id' => $folder,
        'tenant_id' => $tenant, 'created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00',
    ]);
}

function atFolder(string $path, ?int $parent = null, ?int $tenant = null): int
{
    return (int) DB::table('wire_media_folders')->insertGetId([
        'parent_id' => $parent, 'name' => basename($path), 'path' => $path, 'tenant_id' => $tenant,
    ]);
}

/** Attach a file to a record, the row `HasMedia` writes. */
function atUse(int $media, Model|string $owner, int|string|null $key = null): void
{
    DB::table('wire_mediables')->insert([
        'media_id' => $media,
        'mediable_type' => is_string($owner) ? $owner : $owner::class,
        'mediable_id' => $key ?? ($owner instanceof Model ? $owner->getKey() : 0),
        'collection' => 'default',
    ]);
}

function atPost(AtCompany $company): AtPost
{
    return AtPost::query()->create(['tenant_id' => $company->id]);
}

function atTenantOf(string $table, int $id): mixed
{
    return DB::table($table)->where('id', $id)->value('tenant_id');
}

it('gives a file the tenant of the records it is attached to', function () {
    $logo = atFile('logo.png');
    $banner = atFile('banner.png');
    atUse($logo, atPost($this->acme));
    atUse($logo, atPost($this->acme));
    atUse($banner, atPost($this->globex));

    $this->artisan('wire-module-media:assign-tenant')
        ->expectsOutputToContain('Assigned 2 file(s) and 0 folder(s)')
        ->assertSuccessful();

    expect(atTenantOf('wire_media', $logo))->toBe($this->acme->id)
        ->and(atTenantOf('wire_media', $banner))->toBe($this->globex->id)
        // The timestamp is the version in every file URL, and the bytes did not change.
        ->and(DB::table('wire_media')->where('id', $logo)->value('updated_at'))->toBe('2025-01-01 00:00:00');
});

it('reads the tenant of an owner keyed by a ULID, once the key column holds strings', function () {
    (include __DIR__.'/../../database/optional/update_wire_mediables_table_string_morph_keys.php')->up();

    Schema::create('at_ulid_posts', function (Blueprint $t) {
        $t->ulid('id')->primary();
        $t->unsignedBigInteger('tenant_id')->nullable();
    });

    $owner = AtUlidPost::query()->create(['tenant_id' => $this->globex->id]);
    $logo = atFile('logo.png');
    $banner = atFile('banner.png');
    atUse($logo, $owner);
    // An integer-keyed owner on the same, widened column.
    atUse($banner, atPost($this->acme));

    $this->artisan('wire-module-media:assign-tenant')
        ->expectsOutputToContain('Assigned 2 file(s) and 0 folder(s)')
        ->assertSuccessful();

    expect(atTenantOf('wire_media', $logo))->toBe($this->globex->id)
        ->and(atTenantOf('wire_media', $banner))->toBe($this->acme->id);
});

it('leaves a file nothing decides, and says how to decide it', function () {
    $loose = atFile('loose.png');
    $shared = atFile('shared.png');

    // A record every tenant shares, a record that is gone and a class that no
    // longer exists say nothing about whose a file is.
    atUse($shared, AtPage::query()->create());
    atUse($shared, AtPost::class, 999);
    atUse($shared, 'App\\Models\\Gone', 1);

    $this->artisan('wire-module-media:assign-tenant')
        ->expectsOutputToContain('nothing says whose it is; pass --tenant')
        ->expectsOutputToContain('run the command again with a tenant')
        ->assertSuccessful();

    expect(atTenantOf('wire_media', $loose))->toBeNull()
        ->and(atTenantOf('wire_media', $shared))->toBeNull();
});

it('gives the rest the tenant named, while usage still decides what it can', function () {
    $loose = atFile('loose.png');
    $theirs = atFile('theirs.png');
    atUse($theirs, atPost($this->globex));
    $folder = atFolder('Empty');

    // By route key, the way the other commands name a tenant.
    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => 'acme'])->assertSuccessful();

    expect(atTenantOf('wire_media', $loose))->toBe($this->acme->id)
        ->and(atTenantOf('wire_media', $theirs))->toBe($this->globex->id)
        ->and(atTenantOf('wire_media_folders', $folder))->toBe($this->acme->id);
});

it('assigns every row the tenant named when nothing is attached anywhere', function () {
    $files = [atFile('a.png'), atFile('b.png')];

    // By key as well as by route key.
    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => (string) $this->globex->id])->assertSuccessful();

    expect(DB::table('wire_media')->whereIn('id', $files)->pluck('tenant_id')->unique()->all())->toBe([$this->globex->id]);
});

it('never assigns a file records of several tenants use, and says what to do with it', function () {
    $both = atFile('both.png');
    atUse($both, atPost($this->acme));
    atUse($both, atPost($this->globex));

    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => 'acme'])
        ->expectsOutputToContain('used by records of several tenants ('.$this->acme->id.', '.$this->globex->id.')')
        ->expectsOutputToContain('Give each tenant its own copy')
        ->expectsOutputToContain('1 file(s) and 0 folder(s) left without a tenant')
        ->assertSuccessful();

    expect(atTenantOf('wire_media', $both))->toBeNull();
});

it('prints the plan on a dry run and writes nothing', function () {
    $logo = atFile('logo.png');
    atUse($logo, atPost($this->acme));
    $loose = atFile('loose.png');
    $folder = atFolder('Brand');

    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => 'globex', '--dry-run' => true])
        ->expectsTable(['Kind', 'ID', 'Name', 'Tenant', 'Why'], [
            ['file', $logo, 'logo.png', (string) $this->acme->id, 'every record using it is this tenant\'s'],
            ['file', $loose, 'loose.png', (string) $this->globex->id, 'given by --tenant'],
            ['folder', $folder, 'Brand', (string) $this->globex->id, 'given by --tenant'],
        ])
        ->expectsOutputToContain('Would assign 2 file(s) and 1 folder(s)')
        ->assertSuccessful();

    expect(DB::table('wire_media')->whereNotNull('tenant_id')->count())->toBe(0)
        ->and(DB::table('wire_media_folders')->whereNotNull('tenant_id')->count())->toBe(0);
});

it('gives a folder the tenant of everything in it, and leaves the ones it cannot decide', function () {
    $brand = atFolder('Brand');
    $logos = atFolder('Brand/Logos', $brand);
    $spare = atFolder('Brand/Spare', $brand);
    atUse(atFile('logo.png', $logos), atPost($this->acme));
    // A file that already has a tenant counts for its folder too.
    atFile('mark.png', $brand, $this->acme->id);

    $mixed = atFolder('Mixed');
    atUse(atFile('a.png', $mixed), atPost($this->acme));
    atUse(atFile('g.png', $mixed), atPost($this->globex));

    $waiting = atFolder('Waiting');
    atFile('loose.png', $waiting);

    $empty = atFolder('Empty');
    $below = atFolder('Empty/Below', $empty);

    $theirs = atFolder('Theirs', null, $this->globex->id);
    $inside = atFolder('Theirs/Inside', $theirs);
    atUse(atFile('in.png', $inside), atPost($this->acme));

    $rows = collect(app(AssignTenants::class)(null))
        ->where('kind', AssignedTenant::FOLDER)
        ->mapWithKeys(fn (AssignedTenant $row) => [$row->label => $row->reason])
        ->all();

    expect($rows)->toBe([
        'Brand' => TenantAssignment::ByContents,
        'Mixed' => TenantAssignment::SpansTenants,
        'Waiting' => TenantAssignment::HoldsUndecided,
        'Empty' => TenantAssignment::Undecided,
        'Brand/Logos' => TenantAssignment::ByContents,
        'Brand/Spare' => TenantAssignment::FromParent,
        'Empty/Below' => TenantAssignment::ParentElsewhere,
        'Theirs/Inside' => TenantAssignment::ParentElsewhere,
    ])
        ->and(atTenantOf('wire_media_folders', $brand))->toBe($this->acme->id)
        ->and(atTenantOf('wire_media_folders', $logos))->toBe($this->acme->id)
        ->and(atTenantOf('wire_media_folders', $spare))->toBe($this->acme->id)
        ->and(DB::table('wire_media_folders')->whereIn('id', [$mixed, $waiting, $empty, $below, $inside])->whereNotNull('tenant_id')->count())->toBe(0);
});

it('reports a folder whose path the tenant already has, rather than failing on the unique index', function () {
    atFolder('Invoices', null, $this->acme->id);
    $old = atFolder('Invoices');
    atUse(atFile('invoice.pdf', $old), atPost($this->acme));
    $twin = atFolder('Twins');
    atFolder('Twins', null, null);

    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => 'acme'])
        ->expectsOutputToContain('the tenant already has a folder at this path')
        ->assertSuccessful();

    // The first of two old folders at one path takes it; the second is told why not.
    expect(atTenantOf('wire_media_folders', $old))->toBeNull()
        ->and(atTenantOf('wire_media_folders', $twin))->toBe($this->acme->id)
        ->and(DB::table('wire_media_folders')->where('path', 'Twins')->whereNull('tenant_id')->count())->toBe(1);
});

it('refuses to run without tenancy, or with a shared library', function (string $key, mixed $value, string $message) {
    config()->set($key, $value);
    $file = atFile('logo.png');

    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => 'acme'])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(atTenantOf('wire_media', $file))->toBeNull();
})->with([
    'tenancy off' => ['wire-core.tenancy.enabled', false, 'Tenancy is off'],
    'shared library' => ['wire-module-media.tenancy', false, 'not tenant-scoped'],
]);

it('refuses a tenant nobody has', function () {
    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => 'initech'])
        ->expectsOutputToContain('No single tenant has the key or route key [initech]')
        ->assertFailed();
});

it('does nothing the second time', function () {
    $logo = atFile('logo.png');
    atUse($logo, atPost($this->acme));
    atFile('loose.png', atFolder('Brand'));

    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => 'globex'])->assertSuccessful();

    $before = [DB::table('wire_media')->orderBy('id')->get()->all(), DB::table('wire_media_folders')->orderBy('id')->get()->all()];

    $this->artisan('wire-module-media:assign-tenant', ['--tenant' => 'acme'])
        ->expectsOutputToContain('Every file and folder already has a tenant. Nothing to do.')
        ->assertSuccessful();

    expect([DB::table('wire_media')->orderBy('id')->get()->all(), DB::table('wire_media_folders')->orderBy('id')->get()->all()])->toEqual($before);
});

it('works through the library in chunks, one transaction each', function () {
    $files = array_map(fn (int $i) => atFile("f{$i}.png"), range(1, 5));

    DB::enableQueryLog();
    app(AssignTenants::class)($this->acme->id, false, 2);

    $updates = collect(DB::getQueryLog())->filter(fn (array $q) => str_starts_with($q['query'], 'update "wire_media"'));

    expect($updates)->toHaveCount(3)
        ->and(DB::table('wire_media')->whereIn('id', $files)->whereNull('tenant_id')->count())->toBe(0);
});
