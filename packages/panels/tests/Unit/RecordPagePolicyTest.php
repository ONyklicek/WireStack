<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use NyonCode\WireCore\Core\Resources\Concerns\DescribesRecords;
use NyonCode\WireCore\Core\Resources\Contracts\DescribesResource;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireCore\Infolists\Contracts\ProvidesResourceInfolist;
use NyonCode\WireCore\Infolists\Infolist;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Contracts\ProvidesResourceForm;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WirePanels\Resources\Pages\CreatePage;
use NyonCode\WirePanels\Resources\Pages\EditPage;
use NyonCode\WirePanels\Resources\Pages\ViewPage;

/*
 * A record page asks the model's policy, when the model has one.
 *
 * The route asked whether the user may open *this kind* of page; only the
 * policy knows whether they may see or change *this* record. The list page
 * offering Edit only where `update` allows it is no guard, because a URL is not
 * a list — so the page asks on the way in, and again when it saves, the same
 * abilities the manage page puts on its modals. A model with no policy is
 * guarded by its route alone, as before.
 */
class RpOrder extends Model
{
    protected $table = 'rp_orders';

    protected $guarded = [];

    public $timestamps = false;
}

class RpOrderResource implements DescribesResource, ProvidesResourceForm, ProvidesResourceInfolist
{
    use DescribesRecords;

    public static function modelClass(): ?string
    {
        return RpOrder::class;
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('number')]);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('number')]);
    }
}

class RpCreateOrder extends CreatePage
{
    protected static ?string $resource = RpOrderResource::class;
}

class RpEditOrder extends EditPage
{
    protected static ?string $resource = RpOrderResource::class;
}

class RpViewOrder extends ViewPage
{
    protected static ?string $resource = RpOrderResource::class;
}

class RpOrderPolicy
{
    /** @var array<string, bool> */
    public static array $allows = [];

    public function view(Authenticatable $user, RpOrder $order): bool
    {
        return (self::$allows['view'] ?? true) && $order->getAttribute('number') !== 'secret';
    }

    public function create(Authenticatable $user): bool
    {
        return self::$allows['create'] ?? true;
    }

    public function update(Authenticatable $user, RpOrder $order): bool
    {
        return (self::$allows['update'] ?? true) && $order->getAttribute('number') !== 'secret';
    }
}

beforeEach(function () {
    Schema::create('rp_orders', function (Blueprint $table) {
        $table->id();
        $table->string('number')->nullable();
    });

    RpOrder::query()->create(['number' => 'A-1']);
    RpOrder::query()->create(['number' => 'secret']);

    RpOrderPolicy::$allows = [];

    $user = new Authenticatable;
    $user->setAttribute('id', 1);
    $this->be($user);
});

afterEach(function () {
    Schema::dropIfExists('rp_orders');
});

it('opens and saves every page when the model has no policy', function () {
    Livewire::test(RpViewOrder::class, ['record' => 2])->assertOk();
    Livewire::test(RpEditOrder::class, ['record' => 2])->set('data.number', 'B-2')->call('save')->assertOk();
    Livewire::test(RpCreateOrder::class)->set('data.number', 'C-3')->call('save')->assertOk();

    expect(RpOrder::query()->pluck('number')->all())->toBe(['A-1', 'B-2', 'C-3']);
});

it('refuses a view page the policy does not let the user see', function () {
    Gate::policy(RpOrder::class, RpOrderPolicy::class);

    Livewire::test(RpViewOrder::class, ['record' => 1])->assertOk();
    Livewire::test(RpViewOrder::class, ['record' => 2])->assertForbidden();
});

it('refuses an edit page the policy does not let the user update', function () {
    Gate::policy(RpOrder::class, RpOrderPolicy::class);

    Livewire::test(RpEditOrder::class, ['record' => 1])->assertOk();
    Livewire::test(RpEditOrder::class, ['record' => 2])->assertForbidden();
});

it('asks the policy again when the edit saves', function () {
    Gate::policy(RpOrder::class, RpOrderPolicy::class);

    $page = Livewire::test(RpEditOrder::class, ['record' => 1])->set('data.number', 'changed');

    // Revoked while the page was open.
    RpOrderPolicy::$allows['update'] = false;

    $page->call('save')->assertForbidden();

    expect(RpOrder::query()->find(1)->getAttribute('number'))->toBe('A-1');
});

it('refuses a create page the policy does not allow', function () {
    Gate::policy(RpOrder::class, RpOrderPolicy::class);
    RpOrderPolicy::$allows['create'] = false;

    Livewire::test(RpCreateOrder::class)->assertForbidden();
});

it('asks the policy again when the create saves', function () {
    Gate::policy(RpOrder::class, RpOrderPolicy::class);

    $page = Livewire::test(RpCreateOrder::class)->set('data.number', 'C-3');

    RpOrderPolicy::$allows['create'] = false;

    $page->call('save')->assertForbidden();

    expect(RpOrder::query()->count())->toBe(2);
});
