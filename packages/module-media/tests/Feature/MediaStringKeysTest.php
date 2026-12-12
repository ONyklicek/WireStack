<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\MariaDbConnection;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Database\SqlServerConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use NyonCode\WireCore\Foundation\Contracts\ResolvesRecordUrls;
use NyonCode\WireModuleMedia\Concerns\HasMedia;
use NyonCode\WireModuleMedia\Concerns\SyncsMediaUsage;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Support\MediableKeys;
use NyonCode\WireModuleMedia\Support\MediaUsage;
use NyonCode\WireModuleMedia\WireModuleMediaServiceProvider;

/*
 * Records keyed by a ULID or a UUID.
 *
 * `wire_mediables.mediable_id` is an integer column, so such a record had
 * nowhere to write its link. An application opts in by publishing one
 * migration, which widens the column to a string; integer-keyed records keep
 * working on both columns, and so does everything that reads the table.
 */

/** A record keyed by a ULID. */
class SkUlidPost extends Model
{
    use HasMedia;
    use HasUlids;
    use SyncsMediaUsage;

    protected $table = 'sk_ulid_posts';

    protected $guarded = [];

    /** @var array<int, string> */
    protected array $mediaContent = ['body'];
}

/** A record keyed by a UUID. */
class SkUuidPost extends Model
{
    use HasMedia;
    use HasUuids;
    use SyncsMediaUsage;

    protected $table = 'sk_uuid_posts';

    protected $guarded = [];

    /** @var array<int, string> */
    protected array $mediaContent = ['body'];
}

/** A record keyed the way every record was before. */
class SkIntPost extends Model
{
    use HasMedia;

    protected $table = 'sk_int_posts';

    protected $guarded = [];
}

const SK_MIGRATION = __DIR__.'/../../database/optional/update_wire_mediables_table_string_morph_keys.php';

beforeEach(function () {
    Storage::fake('public');

    foreach (glob(__DIR__.'/../../database/migrations/*.php') ?: [] as $migration) {
        (include $migration)->up();
    }

    Schema::create('sk_ulid_posts', function (Blueprint $table) {
        $table->ulid('id')->primary();
        $table->text('body')->nullable();
        $table->timestamps();
    });
    Schema::create('sk_uuid_posts', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->text('body')->nullable();
        $table->timestamps();
    });
    Schema::create('sk_int_posts', function (Blueprint $table) {
        $table->id();
        $table->timestamps();
    });
});

function skStringKeys(): void
{
    (include SK_MIGRATION)->up();
}

function skFile(string $name = 'hero.jpg'): Media
{
    return Media::create(['disk' => 'public', 'path' => 'media/2026/'.$name, 'name' => $name, 'mime_type' => 'image/jpeg']);
}

/** @return array<int, string> */
function skIndexes(): array
{
    return array_map(static fn (array $index): string => implode(',', $index['columns']), Schema::getIndexes('wire_mediables'));
}

/* ── The migration ────────────────────────────────────────────────────────── */

it('is published under a tag of its own, and not with the module migrations', function () {
    $own = ServiceProvider::pathsToPublish(WireModuleMediaServiceProvider::class, 'wire-module-media::string-morph-keys');
    $module = ServiceProvider::pathsToPublish(WireModuleMediaServiceProvider::class, 'wire-module-media::migrations');

    expect(array_map('realpath', array_keys($own)))->toBe([realpath(SK_MIGRATION)])
        ->and(array_values($own)[0])->toMatch('#/migrations/\d{4}_\d{2}_\d{2}_\d{6}_update_wire_mediables_table_string_morph_keys\.php$#')
        ->and(implode("\n", array_keys($module)))->not->toContain('string_morph_keys');
});

it('offers nothing to publish outside the console', function () {
    $saved = [ServiceProvider::$publishes, ServiceProvider::$publishGroups];
    ServiceProvider::$publishes = ServiceProvider::$publishGroups = [];

    $app = app();
    $console = (fn () => $this->isRunningInConsole)->call($app);

    try {
        (fn () => $this->isRunningInConsole = false)->call($app);

        // A web request builds no publish mapping: it reads the application's
        // migrations directory, and nothing outside the console publishes.
        (fn () => $this->publishOptionalMigrations())->call(new WireModuleMediaServiceProvider($app));

        expect(ServiceProvider::pathsToPublish(WireModuleMediaServiceProvider::class, 'wire-module-media::string-morph-keys'))->toBe([]);
    } finally {
        (fn () => $this->isRunningInConsole = $console)->call($app);
        [ServiceProvider::$publishes, ServiceProvider::$publishGroups] = $saved;
    }
});

it('widens the key column to a string and keeps both of its indexes', function () {
    $before = skIndexes();

    skStringKeys();

    expect(MediableKeys::holdsStrings(Schema::getColumnType('wire_mediables', 'mediable_id')))->toBeTrue()
        ->and(skIndexes())->toEqualCanonicalizing($before)
        ->and(skIndexes())->toContain('mediable_type,mediable_id', 'media_id,mediable_type,mediable_id,collection');
});

it('keeps the links already written, and changes nothing when it is run twice', function () {
    $post = SkIntPost::query()->create();
    $post->attachMedia(skFile());

    skStringKeys();
    skStringKeys();

    expect($post->fresh()->media()->pluck('name')->all())->toBe(['hero.jpg'])
        ->and((string) DB::table('wire_mediables')->value('mediable_id'))->toBe((string) $post->getKey());
});

it('puts the integer column back when every key is an integer', function () {
    $post = SkIntPost::query()->create();
    skStringKeys();
    $post->attachMedia(skFile());

    (include SK_MIGRATION)->down();
    (include SK_MIGRATION)->down();

    expect(MediableKeys::holdsStrings(Schema::getColumnType('wire_mediables', 'mediable_id')))->toBeFalse()
        ->and(skIndexes())->toContain('mediable_type,mediable_id', 'media_id,mediable_type,mediable_id,collection')
        ->and($post->fresh()->media()->pluck('name')->all())->toBe(['hero.jpg']);
});

it('refuses to put the integer column back over a ULID it cannot hold', function () {
    skStringKeys();
    SkUlidPost::query()->create()->attachMedia(skFile());

    expect(fn () => (include SK_MIGRATION)->down())
        ->toThrow(RuntimeException::class, 'cannot hold');

    expect(MediableKeys::holdsStrings(Schema::getColumnType('wire_mediables', 'mediable_id')))->toBeTrue()
        ->and(DB::table('wire_mediables')->count())->toBe(1);
});

it('does nothing on a database without the link table', function () {
    Schema::drop('wire_mediables');

    (include SK_MIGRATION)->up();
    (include SK_MIGRATION)->down();

    expect(Schema::hasTable('wire_mediables'))->toBeFalse();
});

/* ── Records keyed by a ULID, a UUID and an integer ───────────────────────── */

dataset('string-keyed records', [
    'a ULID' => [SkUlidPost::class],
    'a UUID' => [SkUuidPost::class],
]);

it('records and reads the files of a record keyed by', function (string $model) {
    skStringKeys();

    $post = $model::query()->create();
    $hero = skFile('hero.jpg');
    $cover = skFile('cover.jpg');

    $post->attachMedia($hero)->attachMedia($cover, 'cover');

    expect($post->media()->pluck('name')->all())->toBe(['hero.jpg'])
        ->and($post->firstMedia('cover')?->name)->toBe('cover.jpg')
        ->and(DB::table('wire_mediables')->where('media_id', $hero->id)->value('mediable_id'))->toBe($post->getKey());

    $post->detachMedia($hero);

    expect($post->media())->toHaveCount(0)
        ->and(MediaUsage::countFor($cover))->toBe(1);
})->with('string-keyed records');

it('eager loads and filters records keyed by', function (string $model) {
    skStringKeys();

    [$with, $without] = [$model::query()->create(), $model::query()->create()];
    $with->attachMedia(skFile());

    $loaded = $model::query()->with('allMedia')->get()->keyBy(fn (Model $post) => $post->getKey());

    expect($loaded[$with->getKey()]->allMedia->pluck('name')->all())->toBe(['hero.jpg'])
        ->and($loaded[$without->getKey()]->allMedia)->toHaveCount(0)
        ->and($model::query()->whereHas('allMedia')->pluck('id')->all())->toBe([$with->getKey()])
        ->and($model::query()->has('allMedia', '<', 1)->pluck('id')->all())->toBe([$without->getKey()]);
})->with('string-keyed records');

it('names a use by a record keyed by', function (string $model) {
    skStringKeys();

    app()->instance(ResolvesRecordUrls::class, new class implements ResolvesRecordUrls
    {
        public function urlForRecord(Model $record, ?string $zone = null): ?string
        {
            return '/posts/'.$record->getKey();
        }
    });

    $post = $model::query()->create();
    $file = skFile();
    $post->attachMedia($file);

    expect(MediaUsage::for($file))->toBe([[
        'type' => class_basename($model),
        'label' => class_basename($model).' #'.$post->getKey(),
        'collection' => 'default',
        'url' => '/posts/'.$post->getKey(),
    ]]);
})->with('string-keyed records');

it('records what the content of a record keyed by points at, and backfills it', function (string $model) {
    skStringKeys();

    $file = skFile();
    $post = $model::query()->create(['body' => '<img src="/storage/media/2026/hero.jpg" data-media-id="'.$file->id.'">']);

    expect($post->media(MediaUsage::CONTENT)->pluck('id')->all())->toBe([$file->id]);

    // Written before the id was kept: the command reads it by URL.
    DB::table('wire_mediables')->delete();
    $model::query()->whereKey($post->getKey())->update(['body' => '<img src="/storage/media/2026/hero.jpg">']);

    $this->artisan('wire-module-media:usage', ['--model' => $model])
        ->expectsOutputToContain('Wrote 1 link(s) across 1 of 1 '.class_basename($model).' record(s).')
        ->assertSuccessful();

    expect($post->media(MediaUsage::CONTENT)->pluck('id')->all())->toBe([$file->id]);
})->with('string-keyed records');

it('keeps integer-keyed records working on the string column', function () {
    skStringKeys();

    [$with, $without] = [SkIntPost::query()->create(), SkIntPost::query()->create()];
    $with->attachMedia(skFile())->attachMedia(skFile('second.jpg'));
    $with->detachMedia(Media::query()->where('name', 'second.jpg')->firstOrFail());

    expect($with->media()->pluck('name')->all())->toBe(['hero.jpg'])
        ->and(SkIntPost::query()->with('allMedia')->find($with->id)->allMedia->pluck('name')->all())->toBe(['hero.jpg'])
        ->and(SkIntPost::query()->whereHas('allMedia')->pluck('id')->all())->toBe([$with->id])
        ->and(SkIntPost::query()->doesntHave('allMedia')->pluck('id')->all())->toBe([$without->id])
        ->and(MediaUsage::for(Media::query()->where('name', 'hero.jpg')->firstOrFail())[0]['label'])->toBe('SkIntPost #'.$with->id);
});

it('keeps integer-keyed records working on the integer column', function () {
    [$with, $without] = [SkIntPost::query()->create(), SkIntPost::query()->create()];
    $with->attachMedia(skFile());

    expect(SkIntPost::query()->with('allMedia')->find($with->id)->allMedia->pluck('name')->all())->toBe(['hero.jpg'])
        ->and(SkIntPost::query()->whereHas('allMedia')->pluck('id')->all())->toBe([$with->id])
        ->and(SkIntPost::query()->doesntHave('allMedia')->pluck('id')->all())->toBe([$without->id]);
});

it('compares an integer key as a string, which PostgreSQL needs against the string column', function () {
    skStringKeys();

    $post = SkIntPost::query()->create();
    $post->attachMedia(skFile());

    $queries = [];
    DB::listen(static function ($query) use (&$queries): void {
        $queries[] = $query;
    });

    SkIntPost::query()->with('allMedia')->get();
    $post->fresh()->media();

    $links = array_values(array_filter($queries, static fn ($query): bool => str_contains($query->sql, 'wire_mediables')));

    // Bound, never inlined, and as a string: an integer inlined into SQL is
    // a type error against a string column there.
    expect($links)->toHaveCount(2)
        ->and($links[0]->bindings)->toContain((string) $post->id)
        ->and($links[0]->bindings)->not->toContain($post->id)
        ->and($links[1]->bindings)->toContain((string) $post->id)
        ->and(SkIntPost::query()->whereHas('allMedia')->toSql())->toContain('CAST("sk_int_posts"."id" AS VARCHAR) = "wire_mediables"."mediable_id"');
});

it('joins without a cast while the column still holds integers', function () {
    expect(SkIntPost::query()->whereHas('allMedia')->toSql())
        ->not->toContain('CAST(')
        ->toContain('"sk_int_posts"."id" = "wire_mediables"."mediable_id"');
});

/* ── Telling the two columns apart ────────────────────────────────────────── */

it('tells a string column from an integer one, as each database names them', function (string $type, bool $strings) {
    expect(MediableKeys::holdsStrings($type))->toBe($strings);
})->with([
    ['varchar', true],
    ['character varying', true],
    ['nvarchar', true],
    ['TEXT', true],
    ['bigint', false],
    ['int8', false],
    ['integer', false],
]);

it('casts an owner key the way each database spells it', function (Connection $connection, string $sql) {
    expect(MediableKeys::castToString($connection, '"posts"."id"'))->toBe($sql);
})->with([
    'mysql' => [fn () => new MySqlConnection(fn () => null, '', '', ['driver' => 'mysql']), 'CAST("posts"."id" AS CHAR)'],
    'mariadb' => [fn () => new MariaDbConnection(fn () => null, '', '', ['driver' => 'mariadb']), 'CAST("posts"."id" AS CHAR)'],
    'sqlsrv' => [fn () => new SqlServerConnection(fn () => null, '', '', ['driver' => 'sqlsrv']), 'CAST("posts"."id" AS NVARCHAR(36))'],
    'pgsql' => [fn () => new PostgresConnection(fn () => null, '', '', ['driver' => 'pgsql']), 'CAST("posts"."id" AS VARCHAR)'],
    'sqlite' => [fn () => new SQLiteConnection(fn () => null, '', '', ['driver' => 'sqlite']), 'CAST("posts"."id" AS VARCHAR)'],
]);
