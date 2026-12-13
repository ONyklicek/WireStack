<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\PreviewAction;
use NyonCode\WireCore\Core\Resources\Concerns\DescribesRecords;
use NyonCode\WireCore\Core\Resources\Contracts\DescribesResource;
use NyonCode\WireCore\Foundation\View\RecordPreview;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireCore\Infolists\Contracts\ProvidesResourceInfolist;
use NyonCode\WireCore\Infolists\Infolist;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Contracts\ProvidesResourceForm;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WirePanels\Resources\Pages\EditPage;
use NyonCode\WirePanels\Resources\Pages\ViewPage;

/*
 * A record's preview on its pages: the PreviewAction slide-over a header opens,
 * and the section a page draws under its content. Both render RecordPreview;
 * what is asserted here is that the page hands them its record, that the URL is
 * the application's, and that the frame is wired to the edit page's own save.
 */

class RpArticle extends Model
{
    protected $table = 'rp_articles';

    protected $guarded = [];

    public $timestamps = false;
}

class RpArticleResource implements DescribesResource, ProvidesResourceForm, ProvidesResourceInfolist
{
    use DescribesRecords;

    public static function modelClass(): ?string
    {
        return RpArticle::class;
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('slug')->required()]);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('slug')]);
    }
}

function rpPreviewUrl(mixed $record): string
{
    return 'https://site.test/preview/'.$record->getAttribute('slug').'?signature=abc';
}

/**
 * What the frame's controller is configured with — `@js` writes it as
 * JSON.parse('…') with its quotes \u-escaped.
 *
 * @return array<string, mixed>
 */
function rpConfig(string $html): array
{
    preg_match("/x-data=\"wireRecordPreview\\(JSON\\.parse\\('(.*?)'\\)\\)\"/", $html, $match);

    return (array) json_decode((string) json_decode('"'.($match[1] ?? '').'"'), true);
}

class RpEditArticle extends EditPage
{
    protected static ?string $resource = RpArticleResource::class;

    protected function headerActions(): array
    {
        return [PreviewAction::make()->previewUrl(fn (RpArticle $record) => rpPreviewUrl($record))];
    }

    protected function previewUrl(mixed $record): ?string
    {
        return rpPreviewUrl($record);
    }
}

/** A page that configures the frame itself. */
class RpViewArticle extends ViewPage
{
    protected static ?string $resource = RpArticleResource::class;

    protected function recordPreview(mixed $record): ?RecordPreview
    {
        return new RecordPreview(url: rpPreviewUrl($record), devices: ['mobile'], refreshOn: null);
    }
}

/** The defaults: no URL named, no section. */
class RpPlainViewArticle extends ViewPage
{
    protected static ?string $resource = RpArticleResource::class;
}

beforeEach(function () {
    Schema::create('rp_articles', function (Blueprint $table) {
        $table->id();
        $table->string('slug');
    });

    $user = new Authenticatable;
    $user->setAttribute('id', 1);
    test()->be($user);
});

it('opens the preview slide-over against the page record', function () {
    $article = RpArticle::query()->create(['slug' => 'hello']);

    $component = Livewire::test(RpEditArticle::class, ['record' => $article->getKey()]);

    expect($component->html())->toContain(e("mountAction('preview')"));

    $html = $component->call('mountAction', 'preview')->html();

    expect($html)->toContain('data-testid="record-preview-frame"')
        ->toContain('src="'.e('https://site.test/preview/hello?signature=abc').'"')
        ->toContain('allow-scripts allow-popups allow-popups-to-escape-sandbox');
});

it('draws the preview section under the edit form, wired to the page save', function () {
    $article = RpArticle::query()->create(['slug' => 'hello']);

    $html = Livewire::test(RpEditArticle::class, ['record' => $article->getKey()])->html();

    expect($html)->toContain('data-testid="panels-record-preview"')
        ->toContain('data-wire="panels-record-preview"')
        ->toContain('wire:submit="save"')
        // The frame listens for the page's `save` — the method the form submits to.
        ->and(rpConfig($html)['refreshOn'] ?? null)->toBe(['save']);

    expect(strpos($html, 'wire:submit="save"'))->toBeLessThan(strpos($html, 'data-testid="panels-record-preview"'));
});

it('carries the URL the save produced, for the reload to read', function () {
    $article = RpArticle::query()->create(['slug' => 'hello']);

    $component = Livewire::test(RpEditArticle::class, ['record' => $article->getKey()])
        ->set('data.slug', 'renamed')
        ->call('save')
        ->assertHasNoErrors();

    expect($article->fresh()->getAttribute('slug'))->toBe('renamed')
        ->and($component->html())->toContain('data-preview-src="'.e('https://site.test/preview/renamed?signature=abc').'"');
});

it('lets a page configure the frame itself', function () {
    $article = RpArticle::query()->create(['slug' => 'hello']);

    $html = Livewire::test(RpViewArticle::class, ['record' => $article->getKey()])->html();

    expect($html)->toContain('data-testid="panels-record-preview"')
        ->toContain('width: 375px;')
        ->not->toContain('record-preview-device-')
        ->and(rpConfig($html)['refreshOn'] ?? null)->toBe([]);
});

it('draws no preview section unless the page names a URL', function () {
    $article = RpArticle::query()->create(['slug' => 'hello']);

    expect(Livewire::test(RpPlainViewArticle::class, ['record' => $article->getKey()])->html())
        ->not->toContain('panels-record-preview')
        ->not->toContain('record-preview-frame');
});
