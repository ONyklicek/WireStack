<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\Runtime\StaleModelException;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A locked form on a page that stays open after saving — an edit page. The lock
 * compares with what the form was filled with; after a save, what the form holds
 * is what it just wrote, and a conflict is something to tell the user, not a
 * server error.
 */

class OllRecord extends Model
{
    protected $table = 'oll_records';

    protected $guarded = [];
}

class OllHost extends Component
{
    use WithForms;

    public int $recordId;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(OllRecord::findOrFail($this->recordId))
            ->statePath('data')
            ->optimisticLock()
            ->schema([TextInput::make('name')->required()]);
    }

    public function mount(): void
    {
        $this->form->fill(['name' => OllRecord::findOrFail($this->recordId)->name]);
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
    Schema::create('oll_records', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->timestamps();
    });
});

afterEach(function () {
    Carbon::setTestNow();
    Schema::dropIfExists('oll_records');
});

it('saves a second time on the same page without reporting its own first save as a conflict', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $record = OllRecord::create(['name' => 'Original']);

    $page = Livewire::test(OllHost::class, ['recordId' => $record->id]);

    Carbon::setTestNow('2026-01-01 10:01:00');
    $page->set('data.name', 'First')->call('save')->assertHasNoErrors();

    Carbon::setTestNow('2026-01-01 10:02:00');
    $page->set('data.name', 'Second')->call('save')->assertHasNoErrors();

    expect($record->fresh()->name)->toBe('Second');
});

it('still refuses a save after its own when someone else saved in between', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $record = OllRecord::create(['name' => 'Original']);

    $page = Livewire::test(OllHost::class, ['recordId' => $record->id]);

    Carbon::setTestNow('2026-01-01 10:01:00');
    $page->set('data.name', 'First')->call('save')->assertHasNoErrors();

    Carbon::setTestNow('2026-01-01 10:02:00');
    OllRecord::query()->whereKey($record->id)->update(['name' => 'Theirs', 'updated_at' => now()]);

    $page->set('data.name', 'Second')->call('save')->assertHasErrors('data');

    expect($record->fresh()->name)->toBe('Theirs');
});

it('reports a conflict as a form error instead of a server error', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $record = OllRecord::create(['name' => 'Original']);

    $page = Livewire::test(OllHost::class, ['recordId' => $record->id]);

    Carbon::setTestNow('2026-01-01 10:05:00');
    OllRecord::query()->whereKey($record->id)->update(['name' => 'Theirs', 'updated_at' => now()]);

    $page->set('data.name', 'Mine')
        ->call('save')
        ->assertHasErrors(['data' => trans('wire-forms::messages.stale')])
        // What the user typed is still there to copy before reloading.
        ->assertSet('data.name', 'Mine');

    expect($record->fresh()->name)->toBe('Theirs');
});

it('reports a conflict no form of the page saved under the form key', function () {
    $record = OllRecord::create(['name' => 'Original']);

    Livewire::test(OllStrayConflictHost::class, ['recordId' => $record->id])
        ->call('approve')
        ->assertHasErrors(['form' => trans('wire-forms::messages.stale')]);
});

class OllStrayConflictHost extends OllHost
{
    public function approve(): void
    {
        // Another record than the form's: the host found it stale on its own.
        throw new StaleModelException(new OllRecord, 'updated_at');
    }
}
