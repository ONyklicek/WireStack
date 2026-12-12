<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use NyonCode\WireCore\Core\Resources\Concerns\DescribesRecords;
use NyonCode\WireCore\Core\Resources\Contracts\DescribesResource;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Contracts\ProvidesResourceForm;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WirePanels\Resources\Pages\EditPage;

/*
 * An edit page stays on its record after saving. With a locked resource form,
 * the second save must compare with what the first one wrote — and a real
 * conflict is a message on the page, not a server error.
 */
class EpolInvoice extends Model
{
    protected $table = 'epol_invoices';

    protected $guarded = [];
}

class EpolInvoiceResource implements DescribesResource, ProvidesResourceForm
{
    use DescribesRecords;

    public static function modelClass(): ?string
    {
        return EpolInvoice::class;
    }

    public function form(Form $form): Form
    {
        return $form->optimisticLock()->schema([TextInput::make('number')->required()]);
    }
}

class EpolEditInvoice extends EditPage
{
    protected static ?string $resource = EpolInvoiceResource::class;
}

beforeEach(function () {
    Schema::create('epol_invoices', function (Blueprint $t) {
        $t->id();
        $t->string('number');
        $t->timestamps();
    });
});

afterEach(function () {
    Carbon::setTestNow();
    Schema::dropIfExists('epol_invoices');
});

it('saves a locked record twice from the same edit page', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $invoice = EpolInvoice::create(['number' => 'INV-1']);

    $page = Livewire::test(EpolEditInvoice::class, ['record' => $invoice->id]);

    Carbon::setTestNow('2026-01-01 10:01:00');
    $page->set('data.number', 'INV-2')->call('save')->assertHasNoErrors();

    Carbon::setTestNow('2026-01-01 10:02:00');
    $page->set('data.number', 'INV-3')->call('save')->assertHasNoErrors();

    expect($invoice->fresh()->number)->toBe('INV-3');
});

it('tells the user about a concurrent save on the page', function () {
    Carbon::setTestNow('2026-01-01 10:00:00');
    $invoice = EpolInvoice::create(['number' => 'INV-1']);

    $page = Livewire::test(EpolEditInvoice::class, ['record' => $invoice->id]);

    Carbon::setTestNow('2026-01-01 10:05:00');
    EpolInvoice::query()->whereKey($invoice->id)->update(['number' => 'THEIRS', 'updated_at' => now()]);

    $page->set('data.number', 'MINE')
        ->call('save')
        ->assertHasErrors(['data' => trans('wire-forms::messages.stale')]);

    expect($invoice->fresh()->number)->toBe('THEIRS');
});
