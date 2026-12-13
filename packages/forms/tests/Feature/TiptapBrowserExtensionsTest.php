<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Livewire\Component;
use Livewire\Features\SupportScriptsAndAssets\SupportScriptsAndAssets;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Exceptions\FormConfigurationException;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * The browser half of an application's TipTap extension: which names an editor
 * waits for, the scripts that register them, and the buttons that run them. The
 * editor's behaviour in the browser — the node surviving an edit, the lock when
 * it does not load — is workbench/scripts/verify-tiptap-extensions.mjs.
 */

const BROWSER_EXT_ULID = '01hzy3k4m5n6p7q8r9s0t1v2w3';

class BrowserExtensionDocument extends Model
{
    protected $table = 'browser_extension_documents';

    protected $guarded = [];

    public $timestamps = false;
}

class BrowserExtensionHost extends Component
{
    use WithForms;

    public ?BrowserExtensionDocument $record = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(int $id): void
    {
        $this->record = BrowserExtensionDocument::query()->find($id);
        $this->form->model($this->record)->fill($this->record->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->record)
            ->schema([
                TiptapEditor::make('body')
                    ->outputJson()
                    ->extensions(['nexusLink', 'mediaReference'], scripts: '/js/nexus-tiptap.js')
                    ->extensionButton('nexusLink', 'Link a document', icon: 'forms:link'),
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
    Schema::dropIfExists('browser_extension_documents');
    Schema::create('browser_extension_documents', function (Blueprint $table): void {
        $table->id();
        $table->text('body')->nullable();
    });

    app(RichContentExtensions::class)
        ->allowNode(
            'nexusLink',
            attributes: ['documentId' => AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')->required()],
            renderedAs: ['a' => ['data-type' => ['nexus-link'], 'data-document-id' => '/^[0-9a-hjkmnp-tv-z]{26}$/i']],
        )
        ->allowNode('mediaReference', attributes: ['mediaId' => AttributeRule::integer(min: 1)->required(), 'alt' => AttributeRule::string()], content: false);
});

it('hands the declared names and the wait to the editor', function () {
    $field = TiptapEditor::make('body')
        ->extensions(['nexusLink'])
        ->extensions(['nexusLink', 'mediaReference'], scripts: ['/a.js', '/b.js'])
        ->extensions([], scripts: '/a.js')
        ->extensionTimeout(1500);

    expect($field->getExtensions())->toBe(['nexusLink', 'mediaReference'])
        ->and($field->getExtensionScripts())->toBe(['/a.js', '/b.js'])
        ->and($field->getAlpineConfig())->toMatchArray([
            'extensions' => ['nexusLink', 'mediaReference'],
            'extensionTimeout' => 1500,
        ])
        ->and(TiptapEditor::make('plain')->getAlpineConfig())->toMatchArray([
            'extensions' => [],
            'extensionTimeout' => 5000,
        ]);
});

it('adds an extension button to the toolbar, where toolbarButtons() can move it', function () {
    $field = TiptapEditor::make('body')->extensionButton('nexusLink', 'Link a document');

    expect($field->getToolbarButtons())->toContain('nexusLink')
        ->and($field->getExtensionButtons())->toBe(['nexusLink' => ['title' => 'Link a document', 'icon' => null, 'label' => null]]);

    $field->toolbarButtons(['nexusLink', 'bold']);

    expect($field->getToolbarButtons())->toBe(['nexusLink', 'bold']);
});

it('refuses a name that is not an identifier, and a button that hides a built-in one', function () {
    expect(fn () => TiptapEditor::make('body')->extensions(["nexus'Link"]))->toThrow(FormConfigurationException::class)
        ->and(fn () => TiptapEditor::make('body')->extensions(['1link']))->toThrow(FormConfigurationException::class)
        ->and(fn () => TiptapEditor::make('body')->extensions([42]))->toThrow(FormConfigurationException::class)
        ->and(fn () => TiptapEditor::make('body')->extensionButton('a b', 'Title'))->toThrow(FormConfigurationException::class)
        ->and(fn () => TiptapEditor::make('body')->extensionButton('bold', 'Bold'))->toThrow(FormConfigurationException::class);
});

it('delivers the scripts with the editor, draws the button and the lock notice', function () {
    $document = BrowserExtensionDocument::query()->create(['body' => null]);

    $component = Livewire::test(BrowserExtensionHost::class, ['id' => $document->id]);

    // `@assets` hands its body to Livewire's registry rather than echoing it.
    Blade::render("@include('wire-forms::components.tiptap-editor', ['field' => \$field])", [
        'field' => TiptapEditor::make('body')->extensions(['nexusLink'], scripts: '/js/nexus-tiptap.js'),
        'errors' => new ViewErrorBag,
    ]);
    SupportScriptsAndAssets::processNonLivewireAssets();

    expect(implode('', SupportScriptsAndAssets::getAssets()))
        ->toContain('<script type="module" src="/js/nexus-tiptap.js"></script>');

    $component
        ->assertSeeHtml('@click="runExtension(&#039;nexusLink&#039;)"')
        ->assertSeeHtml('title="Link a document"')
        ->assertSeeHtml('data-testid="form-editor-data.body-locked"')
        ->assertSee(trans('wire-forms::fields.editor.extensions_unavailable'));
});

it('leaves a document it did not change byte for byte as stored', function () {
    // What a locked editor amounts to on the server: the browser never wrote
    // the field, so the save sees the value the page was given.
    $stored = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"See "},'
        .'{"type":"nexusLink","attrs":{"documentId":"'.BROWSER_EXT_ULID.'"},"content":[{"type":"text","text":"the price list"}]},'
        .'{"type":"mediaReference","attrs":{"mediaId":42,"alt":"Floor plan"}}]}]}';

    $document = BrowserExtensionDocument::query()->create(['body' => $stored]);

    Livewire::test(BrowserExtensionHost::class, ['id' => $document->id])
        ->assertSet('data.body', $stored)
        ->call('save');

    expect(DB::table('browser_extension_documents')->value('body'))->toBe($stored);
});
