<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\RichEditor;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A rich-text value on its way into the database and back into the form.
 *
 * The editor in the browser is not a boundary: a Livewire property takes any
 * string anybody posts to it. So what reaches the column is decided on the
 * server, and so is what a stored value turns into before the RichEditor's
 * contenteditable gets it through innerHTML.
 */

class RichTextXssArticle extends Model
{
    protected $table = 'rich_text_xss_articles';

    protected $guarded = [];

    public $timestamps = false;
}

class RichTextXssHost extends Component
{
    use WithForms;

    public ?RichTextXssArticle $record = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(int $id): void
    {
        $this->record = RichTextXssArticle::query()->find($id);
        $this->form->model($this->record)->fill($this->record->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->record)
            ->schema([
                TiptapEditor::make('body'),
                TiptapEditor::make('doc')->outputJson(),
                RichEditor::make('legacy'),
            ]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

beforeEach(function () {
    Schema::dropIfExists('rich_text_xss_articles');
    Schema::create('rich_text_xss_articles', function (Blueprint $table): void {
        $table->id();
        $table->text('body')->nullable();
        $table->text('doc')->nullable();
        $table->text('legacy')->nullable();
    });
});

function richTextXssArticle(array $attributes = []): RichTextXssArticle
{
    return RichTextXssArticle::query()->create($attributes + ['body' => '<p>ok</p>', 'doc' => null, 'legacy' => '<p>ok</p>']);
}

function richTextXssColumn(RichTextXssArticle $article, string $column): string
{
    return (string) DB::table('rich_text_xss_articles')->where('id', $article->id)->value($column);
}

it('does not store an event handler a TiptapEditor was sent', function () {
    $article = richTextXssArticle();

    Livewire::test(RichTextXssHost::class, ['id' => $article->id])
        ->set('data.body', '<p>Hi <img src=x onerror=alert(1)><script>alert(2)</script></p>')
        ->call('save');

    expect(richTextXssColumn($article, 'body'))
        ->not->toContain('onerror')
        ->not->toContain('<script')
        ->toContain('Hi');
});

it('does not store a javascript: link a TiptapEditor was sent', function () {
    $article = richTextXssArticle();

    Livewire::test(RichTextXssHost::class, ['id' => $article->id])
        ->set('data.body', '<p><a href="javascript:alert(1)">click</a></p>')
        ->call('save');

    expect(richTextXssColumn($article, 'body'))->not->toContain('javascript:')->toContain('click');
});

it('does not store a malicious mark in a TipTap JSON document', function () {
    $article = richTextXssArticle();

    $document = json_encode(['type' => 'doc', 'content' => [[
        'type' => 'paragraph',
        'content' => [[
            'type' => 'text',
            'text' => 'click',
            'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)', 'onclick' => 'alert(2)']]],
        ]],
    ], [
        'type' => 'iframe',
        'attrs' => ['src' => 'https://evil.example'],
    ]]]);

    Livewire::test(RichTextXssHost::class, ['id' => $article->id])
        ->set('data.doc', $document)
        ->call('save');

    expect(richTextXssColumn($article, 'doc'))
        ->not->toContain('javascript:')
        ->not->toContain('onclick')
        ->not->toContain('iframe')
        ->toContain('click');
});

it('does not store an event handler a RichEditor was sent', function () {
    $article = richTextXssArticle();

    Livewire::test(RichTextXssHost::class, ['id' => $article->id])
        ->set('data.legacy', '<div onmouseover="alert(1)">x</div><img src=x onerror=alert(1)>')
        ->call('save');

    expect(richTextXssColumn($article, 'legacy'))
        ->not->toContain('onmouseover')
        ->not->toContain('onerror');
});

it('hands a RichEditor no stored markup that would run in its contenteditable', function () {
    $article = richTextXssArticle(['legacy' => '<p>Old <img src=x onerror=alert(1)></p>']);

    $state = Livewire::test(RichTextXssHost::class, ['id' => $article->id])->get('data.legacy');

    expect($state)->not->toContain('onerror')->toContain('Old');
});
