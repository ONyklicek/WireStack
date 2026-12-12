<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\RichContentExtensions;
use NyonCode\WireForms\Components\Block;
use NyonCode\WireForms\Components\Builder;
use NyonCode\WireForms\Components\Repeater;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * An application with its own TipTap extension upgrades and saves. What it
 * registered survives the save — top level, in a repeater row, in a builder
 * block — and prints on display; what it did not register still goes.
 */

const SAVE_NEXUS_ULID = '01HZY3K4M5N6P7Q8R9S0T1V2W3';

class CustomNodeDocument extends Model
{
    protected $table = 'custom_node_documents';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['sections' => 'array', 'blocks' => 'array'];
}

class CustomNodeHost extends Component
{
    use WithForms;

    public ?CustomNodeDocument $record = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(int $id): void
    {
        $this->record = CustomNodeDocument::query()->find($id);
        $this->form->model($this->record)->fill($this->record->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->record)
            ->schema([
                TiptapEditor::make('body')->outputJson(),
                TiptapEditor::make('html'),
                Repeater::make('sections')->schema([TiptapEditor::make('body')->outputJson()]),
                Builder::make('blocks')->blocks([
                    Block::make('text')->schema([TiptapEditor::make('body')->outputJson()]),
                ]),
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
    Schema::dropIfExists('custom_node_documents');
    Schema::create('custom_node_documents', function (Blueprint $table): void {
        $table->id();
        $table->text('body')->nullable();
        $table->text('html')->nullable();
        $table->json('sections')->nullable();
        $table->json('blocks')->nullable();
    });

    app(RichContentExtensions::class)->allowNode(
        'nexusLink',
        attributes: ['documentId' => AttributeRule::pattern('/^[0-9A-Z]{26}$/')->required()],
        renderedAs: ['a' => ['data-type' => ['nexus-link'], 'data-document-id' => '/^[0-9A-Z]{26}$/']],
    );
});

function customNodeDoc(string $documentId, array $extra = []): array
{
    return ['type' => 'doc', 'content' => [[
        'type' => 'paragraph',
        'content' => [
            ['type' => 'text', 'text' => 'Viz '],
            ['type' => 'nexusLink', 'attrs' => ['documentId' => $documentId] + $extra, 'content' => [['type' => 'text', 'text' => 'Smlouva']]],
        ],
    ]]];
}

it('keeps a registered node through a save, and drops an invalid one', function () {
    $document = CustomNodeDocument::query()->create(['sections' => [], 'blocks' => []]);

    Livewire::test(CustomNodeHost::class, ['id' => $document->id])
        ->set('data.body', json_encode(customNodeDoc(SAVE_NEXUS_ULID, ['onclick' => 'alert(1)'])))
        ->call('save');

    $stored = json_decode((string) DB::table('custom_node_documents')->value('body'), true);

    expect($stored)->toBe(customNodeDoc(SAVE_NEXUS_ULID));

    Livewire::test(CustomNodeHost::class, ['id' => $document->id])
        ->set('data.body', json_encode(customNodeDoc('../../etc/passwd')))
        ->call('save');

    $stored = json_decode((string) DB::table('custom_node_documents')->value('body'), true);

    expect($stored['content'][0]['content'])->toBe([['type' => 'text', 'text' => 'Viz ']]);
});

it('keeps the HTML a registered node renders to through a save, and prints it', function () {
    $document = CustomNodeDocument::query()->create(['sections' => [], 'blocks' => []]);
    $html = '<p><a data-type="nexus-link" data-document-id="'.SAVE_NEXUS_ULID.'" onclick="alert(1)">Smlouva</a></p>';

    Livewire::test(CustomNodeHost::class, ['id' => $document->id])
        ->set('data.html', $html)
        ->call('save');

    $stored = (string) DB::table('custom_node_documents')->value('html');

    expect($stored)->toContain('data-document-id="'.SAVE_NEXUS_ULID.'"')->not->toContain('onclick')
        ->and(Blade::render('<x-wire::rich-content :html="$html" />', ['html' => $stored]))
        ->toContain('data-type="nexus-link" data-document-id="'.SAVE_NEXUS_ULID.'"');
});

it('keeps a registered node in a repeater row and a builder block, and still walks it', function () {
    $bad = customNodeDoc(SAVE_NEXUS_ULID);
    $bad['content'][0]['content'][1]['content'][] = ['type' => 'iframe', 'attrs' => ['src' => 'https://evil.example']];

    $document = CustomNodeDocument::query()->create([
        'sections' => [['body' => json_encode($bad)]],
        'blocks' => [['type' => 'text', 'data' => ['body' => json_encode($bad)]]],
    ]);

    Livewire::test(CustomNodeHost::class, ['id' => $document->id])->call('save');

    $row = CustomNodeDocument::query()->find($document->id);
    $section = json_decode(array_values($row->sections)[0]['body'], true);
    $block = json_decode(array_values($row->blocks)[0]['data']['body'], true);

    expect($section)->toBe(customNodeDoc(SAVE_NEXUS_ULID))
        ->and($block)->toBe(customNodeDoc(SAVE_NEXUS_ULID))
        ->and(array_values($row->blocks)[0]['type'])->toBe('text');
});
