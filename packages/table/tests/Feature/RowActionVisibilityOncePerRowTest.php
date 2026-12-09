<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionGroup;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Concerns\WithTable;
use NyonCode\WireTable\Table;

/**
 * A row asks each of its actions whether it may show once.
 *
 * Drawing a row used to ask a button twice and every item of an action group
 * four times — and each item asked its group again — running the `hidden()`
 * closure and the policy every time. The answers are per record: a row whose
 * record hides an action still hides it, the next row still shows it.
 */
class RavRow extends Model
{
    protected $table = 'rav_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class RavUser extends AuthUser
{
    protected $guarded = [];
}

class RavHost extends Component
{
    use WithTable;

    public static array $asked = [];

    public static function ask(string $what): void
    {
        self::$asked[$what] = (self::$asked[$what] ?? 0) + 1;
    }

    public function table(Table $table): Table
    {
        $hidden = fn (string $name) => function (RavRow $record) use ($name) {
            self::ask($name);

            return $record->name === 'Hide '.$name;
        };

        return $table->model(RavRow::class)
            ->columns([TextColumn::make('name')])
            ->actions([
                Action::make('approve')->label('Approve')->hidden($hidden('approve'))->authorize('approve-row')->action(fn () => null),
                ActionGroup::make([
                    Action::make('copy')->label('Copy')->hidden($hidden('copy'))->authorize('approve-row')->action(fn () => null),
                    Action::make('mail')->label('Mail')->hidden($hidden('mail'))->action(fn () => null),
                    Action::make('drop')->label('Drop')->hidden($hidden('drop'))->action(fn () => null),
                ])->hidden($hidden('group')),
            ]);
    }

    public function render()
    {
        return $this->getTableProperty();
    }
}

beforeEach(function () {
    Schema::create('rav_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    foreach (['Plain', 'Hide approve', 'Hide copy', 'Plain 2'] as $name) {
        RavRow::create(['name' => $name]);
    }

    RavHost::$asked = [];
    Gate::define('approve-row', function ($user, $record) {
        RavHost::ask('gate');

        return true;
    });

    $user = new RavUser(['name' => 'u']);
    $user->id = 1;
    $this->actingAs($user);
});

afterEach(fn () => Schema::dropIfExists('rav_rows'));

it('asks each action once per row', function () {
    $html = Livewire::test(RavHost::class)->html();

    // Four rows: one ask each per action, the group's own rule included.
    expect(RavHost::$asked['approve'])->toBe(4)
        ->and(RavHost::$asked['group'])->toBe(4)
        ->and(RavHost::$asked['copy'])->toBe(4)
        ->and(RavHost::$asked['mail'])->toBe(4)
        ->and(RavHost::$asked['drop'])->toBe(4)
        // approve on 3 rows + copy on 3 rows: the policy only for a shown action.
        ->and(RavHost::$asked['gate'])->toBe(6);

    preg_match_all('/data-testid="action-approve"/', $html, $approve);
    expect(count($approve[0]))->toBe(3);
});

it('still decides per record', function () {
    $html = Livewire::test(RavHost::class)->html();

    preg_match_all('/<tr[^>]*data-row-key="(\d+)".*?<\/tr>/s', $html, $rows);
    $byName = array_combine(
        array_map(fn ($id) => RavRow::find($id)->name, $rows[1]),
        $rows[0],
    );

    expect($byName['Hide approve'])->not->toContain('action-approve')
        ->and($byName['Plain'])->toContain('action-approve')
        ->and($byName['Hide copy'])->not->toContain('menu-action-copy')->toContain('Mail')
        ->and($byName['Plain 2'])->toContain('Copy');
});
