<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\Tags;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * `Tags::make('tags')->relationship('tags', 'name')` — the many-to-many mode the
 * docs describe: an edit form shows the record's related rows by their title,
 * and a save syncs the relation to the chips, creating a row for a new tag
 * (unless allowNew(false) keeps the list closed). A plain Tags field keeps
 * writing its own column.
 */

class TrsyArticle extends Model
{
    protected $table = 'trsy_articles';

    protected $guarded = [];

    protected $casts = ['keywords' => 'array'];

    public $timestamps = false;

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(TrsyTag::class, 'trsy_article_tag', 'article_id', 'tag_id');
    }
}

class TrsyTag extends Model
{
    protected $table = 'trsy_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class TrsyHost extends Component
{
    use WithForms;

    public static bool $allowNew = true;

    public ?int $articleId = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(TrsyArticle::find($this->articleId) ?? TrsyArticle::class)
            ->statePath('data')
            ->schema([
                TextInput::make('title'),
                Tags::make('tags')->relationship('tags', 'name')->allowNew(self::$allowNew),
                Tags::make('keywords'),
            ]);
    }

    public function mount(): void
    {
        $this->form->fill(TrsyArticle::find($this->articleId)?->attributesToArray() ?? []);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

beforeEach(function () {
    TrsyHost::$allowNew = true;

    Schema::create('trsy_articles', function (Blueprint $t) {
        $t->id();
        $t->string('title')->nullable();
        $t->json('keywords')->nullable();
    });
    Schema::create('trsy_tags', function (Blueprint $t) {
        $t->id();
        $t->string('name')->unique();
    });
    Schema::create('trsy_article_tag', function (Blueprint $t) {
        $t->foreignId('article_id');
        $t->foreignId('tag_id');
    });
});

afterEach(function () {
    Schema::dropIfExists('trsy_article_tag');
    Schema::dropIfExists('trsy_tags');
    Schema::dropIfExists('trsy_articles');
});

it('syncs the relation to the chips, creating a row for a new tag', function () {
    TrsyTag::create(['name' => 'php']);

    Livewire::test(TrsyHost::class)
        ->set('data.title', 'Hello')
        ->set('data.tags', ['php', 'laravel'])
        ->set('data.keywords', ['a', 'b'])
        ->call('save')
        ->assertHasNoErrors();

    $article = TrsyArticle::first();

    expect($article->tags->pluck('name')->sort()->values()->all())->toBe(['laravel', 'php'])
        ->and(TrsyTag::count())->toBe(2)
        ->and($article->keywords)->toBe(['a', 'b']);
});

it('shows the related rows of an edited record and detaches a removed chip', function () {
    $article = TrsyArticle::create(['title' => 'x']);
    $article->tags()->attach([TrsyTag::create(['name' => 'php'])->id, TrsyTag::create(['name' => 'go'])->id]);

    Livewire::test(TrsyHost::class, ['articleId' => $article->id])
        ->assertSet('data.tags', ['php', 'go'])
        ->set('data.tags', ['php'])
        ->call('save')
        ->assertHasNoErrors();

    expect($article->fresh()->tags->pluck('name')->all())->toBe(['php']);
});

it('refuses a new tag when the list is closed, and attaches existing rows', function () {
    TrsyHost::$allowNew = false;
    TrsyTag::create(['name' => 'php']);

    Livewire::test(TrsyHost::class)
        ->set('data.tags', ['php', 'invented'])
        ->call('save')
        ->assertHasErrors(['data.tags.1'])
        ->set('data.tags', ['php'])
        ->call('save')
        ->assertHasNoErrors();

    expect(TrsyArticle::first()->tags->pluck('name')->all())->toBe(['php'])
        ->and(TrsyTag::count())->toBe(1);
});

it('loads nothing for a plain Tags field, which is a column', function () {
    $tags = Tags::make('keywords');

    expect($tags->savesAfterRecord())->toBeFalse()
        ->and($tags->loadStateFromRecord(new TrsyArticle))->toBeNull();
});
