<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Concerns\InteractsWithAutosave;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\Runtime\StaleModelException;
use NyonCode\WireForms\Forms\WithForms;

/*
 * The server half of autosave: it writes through the host's own save, answers a
 * status instead of throwing, and refuses to overwrite a record that changed
 * under the page. When it fires is the browser's — the wire-autosave driver.
 */

class AutosaveArticle extends Model
{
    protected $table = 'autosave_articles';

    protected $guarded = [];
}

class AutosaveHost extends Component
{
    use InteractsWithAutosave;
    use WithForms;

    public ?AutosaveArticle $record = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public bool $conflictShown = false;

    public bool $throwOwnConflict = false;

    public bool $unlocked = false;

    public function mount(int $id): void
    {
        $this->record = AutosaveArticle::query()->find($id);
        $this->form->model($this->record)->fill($this->record->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->model($this->record)
            ->optimisticLock($this->unlocked ? null : 'updated_at')
            ->schema([TextInput::make('title')->required()->maxLength(50)]);
    }

    public function save(): void
    {
        $this->form->save();
    }

    protected function performAutosave(): void
    {
        if ($this->throwOwnConflict) {
            throw new StaleModelException($this->record, 'updated_at');
        }

        $this->form->save();
    }

    protected function autosaveConflicted(StaleModelException $e): void
    {
        $this->conflictShown = true;
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @include('wire-forms::partials.autosave', ['config' => $this->autosaveConfig(delay: 1500)])
                {{ $this->form }}
            </div>
            BLADE;
    }
}

beforeEach(function () {
    Schema::dropIfExists('autosave_articles');
    Schema::create('autosave_articles', function (Blueprint $table): void {
        $table->id();
        $table->string('title')->nullable();
        $table->timestamps();
    });

    $this->travelTo(now()->startOfSecond());
});

function autosaveArticle(): AutosaveArticle
{
    return AutosaveArticle::query()->create(['title' => 'First draft']);
}

it('writes through the host and answers saved', function () {
    $article = autosaveArticle();

    $this->travel(5)->seconds();

    Livewire::test(AutosaveHost::class, ['id' => $article->id])
        ->set('data.title', 'Second draft')
        ->call('autosave')
        ->assertReturned(['status' => 'saved'])
        ->assertHasNoErrors();

    expect(AutosaveArticle::query()->value('title'))->toBe('Second draft');
});

it('keeps autosaving after its own saves — its own write is never a conflict', function () {
    $article = autosaveArticle();
    $page = Livewire::test(AutosaveHost::class, ['id' => $article->id]);

    $this->travel(5)->seconds();
    $page->set('data.title', 'Two')->call('autosave')->assertReturned(['status' => 'saved']);

    $this->travel(5)->seconds();
    $page->set('data.title', 'Three')->call('save');

    $this->travel(5)->seconds();
    $page->set('data.title', 'Four')->call('autosave')->assertReturned(['status' => 'saved']);

    expect(AutosaveArticle::query()->value('title'))->toBe('Four');
});

it('answers a conflict and writes nothing when the record changed elsewhere', function () {
    $article = autosaveArticle();
    $page = Livewire::test(AutosaveHost::class, ['id' => $article->id]);

    $this->travel(5)->seconds();
    AutosaveArticle::query()->find($article->id)->update(['title' => 'Somebody else']);

    $this->travel(5)->seconds();
    $page->set('data.title', 'Mine')
        ->call('autosave')
        ->assertReturned(['status' => 'conflict'])
        ->assertSet('conflictShown', true)
        ->assertHasErrors(['data']);

    expect(AutosaveArticle::query()->value('title'))->toBe('Somebody else');
});

it('answers invalid with the errors on the form, and writes nothing', function () {
    $article = autosaveArticle();

    Livewire::test(AutosaveHost::class, ['id' => $article->id])
        ->set('data.title', '')
        ->call('autosave')
        ->assertReturned(['status' => 'invalid'])
        ->assertHasErrors('data.title');

    expect(AutosaveArticle::query()->value('title'))->toBe('First draft');
});

it('turns the host\'s own conflict into the same answer', function () {
    $article = autosaveArticle();

    Livewire::test(AutosaveHost::class, ['id' => $article->id])
        ->set('throwOwnConflict', true)
        ->set('data.title', 'Mine')
        ->call('autosave')
        ->assertReturned(['status' => 'conflict'])
        ->assertSet('conflictShown', true);

    expect(AutosaveArticle::query()->value('title'))->toBe('First draft');
});

it('writes last-wins on a form without the lock, as its own save would', function () {
    $article = autosaveArticle();
    $page = Livewire::test(AutosaveHost::class, ['id' => $article->id])->set('unlocked', true);

    $this->travel(5)->seconds();
    AutosaveArticle::query()->find($article->id)->update(['title' => 'Somebody else']);

    $page->set('data.title', 'Mine')->call('autosave')->assertReturned(['status' => 'saved']);

    expect(AutosaveArticle::query()->value('title'))->toBe('Mine');
});

it('sends no "saved" notification for an autosave, and still does for the button', function () {
    $article = autosaveArticle();
    $page = Livewire::test(AutosaveHost::class, ['id' => $article->id]);

    $page->set('data.title', 'Quiet')->call('autosave');
    expect(json_encode($page->effects))->not->toContain(__('wire-forms::messages.updated'));

    $this->travel(5)->seconds();
    $page->set('data.title', 'Loud')->call('save');
    expect(json_encode($page->effects))->toContain(__('wire-forms::messages.updated'));
});

it('renders the controller and the indicator', function () {
    $article = autosaveArticle();

    Livewire::test(AutosaveHost::class, ['id' => $article->id])
        ->assertSeeHtml('data-testid="form-autosave"')
        ->assertSeeHtml('data-testid="form-autosave-status"')
        ->assertSeeHtml('wireAutosave(')
        ->assertSee(trans('wire-forms::fields.autosave.conflict'));
});
