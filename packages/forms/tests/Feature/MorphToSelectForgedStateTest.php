<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireForms\Components\MorphToSelect;
use NyonCode\WireForms\Components\MorphToSelect\Type;
use NyonCode\WireForms\Components\Toggle;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;

/*
 * A MorphToSelect writes two columns, `{name}_type` and `{name}_id`, read from
 * the state the browser sends back. Both must name something the field offers:
 * a type it declares and a record that type's (possibly scoped) query returns —
 * and neither is written when the field is hidden or disabled.
 */

class MfsPost extends Model
{
    protected $table = 'mfs_posts';

    protected $guarded = [];

    public $timestamps = false;
}

class MfsSecret extends Model
{
    protected $table = 'mfs_secrets';

    protected $guarded = [];

    public $timestamps = false;
}

class MfsComment extends Model
{
    protected $table = 'mfs_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class MfsHost extends Component
{
    use WithForms;

    public static bool $disabled = false;

    /** @var array<string, mixed> */
    public array $data = [];

    public function form(Form $form): Form
    {
        return $form
            ->model(MfsComment::class)
            ->statePath('data')
            ->schema([
                Toggle::make('attach')->default(true)->dehydrated(false),
                MorphToSelect::make('commentable')
                    ->visibleWhen('attach', true)
                    ->disabled(self::$disabled)
                    ->types([
                        Type::make(MfsPost::class)->titleAttribute('title')
                            ->modifyOptionsQueryUsing(fn (Builder $query): Builder => $query->where('published', true)),
                    ]),
            ]);
    }

    public function mount(): void
    {
        $this->form->fill([]);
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
    MfsHost::$disabled = false;

    Schema::create('mfs_posts', function (Blueprint $t) {
        $t->id();
        $t->string('title');
        $t->boolean('published')->default(true);
    });
    Schema::create('mfs_secrets', function (Blueprint $t) {
        $t->id();
        $t->string('title');
    });
    Schema::create('mfs_comments', function (Blueprint $t) {
        $t->id();
        $t->string('commentable_type')->nullable();
        $t->unsignedBigInteger('commentable_id')->nullable();
    });
});

afterEach(function () {
    Schema::dropIfExists('mfs_comments');
    Schema::dropIfExists('mfs_secrets');
    Schema::dropIfExists('mfs_posts');
});

it('refuses a type the field does not declare', function () {
    $secret = MfsSecret::create(['title' => 'x']);

    Livewire::test(MfsHost::class)
        ->set('data.commentable_type', MfsSecret::class)
        ->set('data.commentable_id', $secret->id)
        ->call('save')
        ->assertHasErrors(['data.commentable_type']);

    expect(MfsComment::count())->toBe(0);
});

it('refuses a record outside the type\'s scoped query', function () {
    $draft = MfsPost::create(['title' => 'draft', 'published' => false]);

    Livewire::test(MfsHost::class)
        ->set('data.commentable_type', MfsPost::class)
        ->set('data.commentable_id', $draft->id)
        ->call('save')
        ->assertHasErrors(['data.commentable_id']);

    expect(MfsComment::count())->toBe(0);
});

it('accepts a record the type offers, and an empty pair', function () {
    $post = MfsPost::create(['title' => 'ok']);

    Livewire::test(MfsHost::class)
        ->set('data.commentable_type', MfsPost::class)
        ->set('data.commentable_id', $post->id)
        ->call('save')
        ->assertHasNoErrors()
        ->set('data.commentable_type', null)
        ->set('data.commentable_id', null)
        ->call('save')
        ->assertHasNoErrors();

    expect(MfsComment::pluck('commentable_id')->all())->toBe([$post->id, null]);
});

it('writes neither column of a hidden or a disabled morph select', function (bool $disabled) {
    MfsHost::$disabled = $disabled;
    $post = MfsPost::create(['title' => 'ok']);

    Livewire::test(MfsHost::class)
        ->set('data.attach', $disabled)
        ->set('data.commentable_type', MfsPost::class)
        ->set('data.commentable_id', $post->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(MfsComment::first()->commentable_type)->toBeNull()
        ->and(MfsComment::first()->commentable_id)->toBeNull();
})->with(['hidden' => false, 'disabled' => true]);

it('refuses half a pair: a type with no record', function () {
    Livewire::test(MfsHost::class)
        ->set('data.commentable_type', MfsPost::class)
        ->set('data.commentable_id', null)
        ->call('save')
        ->assertHasErrors(['data.commentable_id']);

    expect(MfsComment::count())->toBe(0);
});
