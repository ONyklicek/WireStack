<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Columns\TextInputColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/**
 * A column's permission is asked once per user, not once per cell.
 *
 * Neither `permission()` nor `editPermission()` is given the row, so their
 * answer is the same for every cell of the column — and every cell used to run
 * it through the Gate again: ten gated columns on 500 rows were 5,000 Gate
 * calls, measured at about 48 µs each.
 */
class CaoRow extends Model
{
    protected $table = 'cao_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class CaoUser extends AuthUser
{
    protected $guarded = [];
}

class CaoHost extends Component
{
    use WithTable;

    public function table(Table $table): Table
    {
        return $table->model(CaoRow::class)->columns([
            TextColumn::make('name')->permission('see-name'),
            TextColumn::make('secret')->permission('see-secret'),
            TextInputColumn::make('note')->editPermission('edit-note'),
        ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('cao_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('secret');
        $t->string('note');
    });

    foreach (range(1, 6) as $i) {
        CaoRow::create(['name' => "Name {$i}", 'secret' => "Secret {$i}", 'note' => "Note {$i}"]);
    }

    $this->asked = [];
    Gate::before(function ($user, string $ability) {
        $this->asked[$ability] = ($this->asked[$ability] ?? 0) + 1;

        return null;
    });
    Gate::define('see-name', fn ($user) => true);
    Gate::define('see-secret', fn ($user) => (bool) $user->admin);
    Gate::define('edit-note', fn ($user) => (bool) $user->admin);
});

afterEach(fn () => Schema::dropIfExists('cao_rows'));

function caoUser(int $id, bool $admin): CaoUser
{
    $user = new CaoUser(['name' => 'u', 'admin' => $admin]);
    $user->id = $id;

    return $user;
}

it('asks the Gate once per column, however many rows', function () {
    $this->actingAs(caoUser(1, true));

    $html = Livewire::test(CaoHost::class)->html();

    expect($html)->toContain('Secret 6')->toContain('Name 6')
        ->and(substr_count($html, 'data-testid="table-editable-note"'))->toBe(6)
        // A handful for the header, the plan and the first cell — not one per cell.
        ->and($this->asked['see-name'])->toBeLessThan(6)
        ->and($this->asked['see-secret'])->toBeLessThan(6)
        // editPermission() is asked of the Gate with the record (a policy may
        // answer per row), so it is asked per row, not once per user.
        ->and($this->asked['edit-note'])->toBeLessThanOrEqual(2 * 6);
});

it('still answers for each user on their own', function () {
    $this->actingAs(caoUser(1, false));
    $denied = Livewire::test(CaoHost::class)->html();

    $this->actingAs(caoUser(2, true));
    $allowed = Livewire::test(CaoHost::class)->html();

    expect($denied)->not->toContain('Secret 1')->toContain('Name 1')
        ->and(substr_count($denied, 'data-testid="table-editable-note"'))->toBe(0)
        ->and($allowed)->toContain('Secret 1')
        ->and(substr_count($allowed, 'data-testid="table-editable-note"'))->toBe(6);
});
