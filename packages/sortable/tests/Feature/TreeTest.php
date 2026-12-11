<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireSortable\Concerns\WithTree;
use NyonCode\WireSortable\Contracts\MovesTreeNodes;
use NyonCode\WireSortable\Exceptions\TreeConfigurationException;
use NyonCode\WireSortable\Exceptions\TreeMoveException;
use NyonCode\WireSortable\Tree\Actions\MoveTreeNode;
use NyonCode\WireSortable\Tree\Stores\AdjacencyList;
use NyonCode\WireSortable\Tree\Support\TreeStructure;
use NyonCode\WireSortable\Tree\Tree;
use NyonCode\WireSortable\Tree\TreeMove;
use NyonCode\WireSortable\Tree\TreeStep;

/*
 * A tree: nodes under parents, moved by drag (parent + position) or by a
 * keyboard step. What is proven here is the server's half — the browser half
 * (the sideways drag, the roving focus) is verify-sortable-tree.mjs:
 *
 * - a move lands where it was sent and leaves both sibling lists numbered 1..n;
 * - a move that would close a loop, pass maxDepth, leave the tree's query, act
 *   on a tree that changed since it was drawn, or that the host refuses,
 *   writes nothing at all;
 * - the write is the tree's MovesTreeNodes, so a nested set can take it over.
 */
class TrNode extends Model
{
    protected $table = 'tr_nodes';

    protected $guarded = [];

    public $timestamps = false;
}

class TrTree extends Component
{
    use WithTree;

    public static ?int $maxDepth = null;

    public static ?int $expandedDepth = null;

    public static bool $reorderable = true;

    public static ?MovesTreeNodes $mover = null;

    /** @var list<string> */
    public array $moves = [];

    public function tree(Tree $tree): Tree
    {
        $tree = $tree
            ->model(TrNode::class)
            ->query(fn ($query) => $query->where('menu', 'main'))
            ->label('Main menu')
            ->orderColumn('position')
            ->maxDepth(static::$maxDepth)
            ->expandedDepth(static::$expandedDepth)
            ->reorderable(fn () => static::$reorderable)
            ->nodeTitle('title')
            ->nodeDescription(fn (TrNode $node) => $node->getAttribute('note'))
            ->nodeUrl(fn (TrNode $node) => '/nodes/'.$node->getKey());

        return static::$mover === null ? $tree : $tree->moveUsing(static::$mover);
    }

    /** Nothing goes under "Locked". */
    protected function canMoveTreeNode(Model $record, ?Model $parent): bool
    {
        return $parent?->getAttribute('title') !== 'Locked';
    }

    protected function treeNodeMoved(Model $record, ?string $from, ?string $to): void
    {
        $this->moves[] = $record->getKey().':'.($from ?? 'root').'>'.($to ?? 'root');
    }

    public function render(): string
    {
        return '<div>@include(\'wire-sortable::tree.content\')</div>';
    }
}

/** Seed by title: [title => parent title|null], in sibling order. */
function trSeed(array $nodes, string $menu = 'main'): void
{
    $positions = [];

    foreach ($nodes as $title => $parent) {
        $parentId = $parent === null ? null : TrNode::query()->where('title', $parent)->value('id');
        $positions[$parent ?? ''] = ($positions[$parent ?? ''] ?? 0) + 1;

        TrNode::query()->create(['title' => $title, 'parent_id' => $parentId, 'position' => $positions[$parent ?? ''], 'menu' => $menu]);
    }
}

function trId(string $title): int
{
    return (int) TrNode::query()->where('title', $title)->value('id');
}

/** Children of a title (null: roots) in stored order, with their positions: ['A:1', 'B:2']. */
function trChildren(?string $parent): array
{
    return TrNode::query()
        ->where('menu', 'main')
        ->where('parent_id', $parent === null ? null : trId($parent))
        ->orderBy('position')->orderBy('id')
        ->get()
        ->map(fn (TrNode $node) => $node->title.':'.$node->position)
        ->all();
}

beforeEach(function () {
    Schema::create('tr_nodes', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->foreignId('parent_id')->nullable();
        $table->integer('position')->nullable();
        $table->string('menu')->default('main');
        $table->string('note')->nullable();
    });

    TrTree::$maxDepth = null;
    TrTree::$expandedDepth = null;
    TrTree::$reorderable = true;
    TrTree::$mover = null;

    // Home
    // About
    //   Team
    //     Jobs
    //   History
    // Contact
    // Locked
    trSeed([
        'Home' => null,
        'About' => null,
        'Team' => 'About',
        'Jobs' => 'Team',
        'History' => 'About',
        'Contact' => null,
        'Locked' => null,
    ]);
});

afterEach(function () {
    Schema::dropIfExists('tr_nodes');
    TrNode::flushEventListeners();
});

it('draws the nodes depth first, as an ARIA tree with levels and positions', function () {
    trSeed(['Elsewhere' => null], 'footer');

    $html = Livewire::test(TrTree::class)->html();

    expect($html)
        ->toContain('role="tree"')
        ->toContain('aria-label="Main menu"')
        ->not->toContain('Elsewhere');

    preg_match_all('/data-testid="tree-node-(\d+)"/', $html, $keys);
    $titles = array_map(fn ($id) => TrNode::query()->find($id)->title, $keys[1]);

    expect($titles)->toBe(['Home', 'About', 'Team', 'Jobs', 'History', 'Contact', 'Locked']);

    $team = trId('Team');
    expect($html)
        ->toMatch('/data-testid="tree-node-'.$team.'"[^>]*aria-level="2"[^>]*aria-posinset="1"[^>]*aria-setsize="2"[^>]*aria-expanded="true"/s')
        ->toContain('href="/nodes/'.$team.'"');
});

it('hides the children of a closed node and opens it on a toggle', function () {
    TrTree::$expandedDepth = 1;

    $component = Livewire::test(TrTree::class);

    expect($component->html())
        ->toContain('data-testid="tree-node-'.trId('Team').'"')
        ->not->toContain('data-testid="tree-node-'.trId('Jobs').'"')
        ->toMatch('/data-testid="tree-node-'.trId('Team').'"[^>]*aria-expanded="false"/s')
        ->toContain('1 item inside');

    $component->call('toggleTreeNode', (string) trId('Team'));
    expect($component->html())->toContain('data-testid="tree-node-'.trId('Jobs').'"');

    $component->call('toggleTreeNode', trId('Team'));
    expect($component->html())->not->toContain('data-testid="tree-node-'.trId('Jobs').'"');

    // A key that is not a key toggles nothing.
    $component->call('toggleTreeNode', ['x'])->assertSet('treeToggled', []);
});

it('starts closed at the roots with expandedDepth(0)', function () {
    TrTree::$expandedDepth = 0;

    expect(Livewire::test(TrTree::class)->html())
        ->not->toContain('data-testid="tree-node-'.trId('Team').'"')
        ->toMatch('/data-testid="tree-node-'.trId('About').'"[^>]*aria-expanded="false"/s');
});

it('moves a node under a new parent and keeps both sibling lists contiguous', function () {
    Livewire::test(TrTree::class)
        ->call('moveTreeNode', (string) trId('Contact'), (string) trId('About'), 1, '')
        ->assertSet('treeStatus', 'Contact moved under About.')
        ->assertSet('moves', [trId('Contact').':root>'.trId('About')]);

    expect(trChildren('About'))->toBe(['Team:1', 'Contact:2', 'History:3'])
        ->and(trChildren(null))->toBe(['Home:1', 'About:2', 'Locked:3']);
});

it('reorders inside one parent', function () {
    Livewire::test(TrTree::class)->call('moveTreeNode', trId('Locked'), null, 0, null);

    expect(trChildren(null))->toBe(['Locked:1', 'Home:2', 'About:3', 'Contact:4']);
});

it('moves a branch to the root, its children with it', function () {
    Livewire::test(TrTree::class)
        ->call('moveTreeNode', trId('Team'), '', 99, (string) trId('About'))
        ->assertSet('treeStatus', 'Team moved to the top level.');

    expect(trChildren(null))->toBe(['Home:1', 'About:2', 'Contact:3', 'Locked:4', 'Team:5'])
        ->and(trChildren('About'))->toBe(['History:1'])
        ->and(trChildren('Team'))->toBe(['Jobs:1']);
});

it('repairs gaps and ties in a sibling list the first time it is touched', function () {
    TrNode::query()->whereIn('title', ['Home', 'About'])->update(['position' => 5]);
    TrNode::query()->where('title', 'Contact')->update(['position' => null]);

    Livewire::test(TrTree::class)->call('moveTreeNode', trId('Locked'), null, 0, '');

    expect(trChildren(null))->toBe(['Locked:1', 'Contact:2', 'Home:3', 'About:4']);
});

it('writes nothing for a drop where the node already is', function () {
    $component = Livewire::test(TrTree::class)->call('moveTreeNode', trId('Team'), trId('About'), 0, trId('About'));

    $component->assertSet('moves', [])->assertSet('treeStatus', '');
});

it('refuses a move that would close a loop', function (string $node, string $parent) {
    $before = TrNode::query()->orderBy('id')->get(['parent_id', 'position'])->toArray();

    Livewire::test(TrTree::class)
        ->call('moveTreeNode', trId($node), trId($parent), 0)
        ->assertSet('treeStatus', 'An item cannot move inside itself.')
        ->assertSet('moves', []);

    expect(TrNode::query()->orderBy('id')->get(['parent_id', 'position'])->toArray())->toBe($before);
})->with([
    'under its child' => ['About', 'Team'],
    'under its grandchild' => ['About', 'Jobs'],
    'under itself' => ['Team', 'Team'],
]);

it('refuses a move past maxDepth, counting the branch it carries', function () {
    TrTree::$maxDepth = 3;

    // Team carries Jobs: under History it would reach a fourth level.
    Livewire::test(TrTree::class)
        ->call('moveTreeNode', trId('Team'), trId('History'), 0)
        ->assertSet('treeStatus', 'That would make the tree deeper than 3 levels.');

    expect(trChildren('About'))->toBe(['Team:1', 'History:2']);

    // Jobs alone fits there.
    Livewire::test(TrTree::class)->call('moveTreeNode', trId('Jobs'), trId('History'), 0);

    expect(trChildren('History'))->toBe(['Jobs:1']);
});

it('refuses a move the host does not allow, or on a tree that is not reorderable', function () {
    Livewire::test(TrTree::class)
        ->call('moveTreeNode', trId('Home'), trId('Locked'), 0)
        ->assertSet('treeStatus', 'You cannot move this item.');

    TrTree::$reorderable = false;

    $component = Livewire::test(TrTree::class)
        ->call('moveTreeNode', trId('Home'), trId('About'), 0)
        ->assertSet('treeStatus', 'You cannot move this item.');

    expect(trChildren(null))->toBe(['Home:1', 'About:2', 'Contact:3', 'Locked:4'])
        ->and($component->html())->not->toContain('data-tree-handle');
});

it('refuses a node or a parent outside the tree\'s query', function () {
    trSeed(['Footer' => null], 'footer');

    Livewire::test(TrTree::class)
        ->call('moveTreeNode', trId('Footer'), trId('About'), 0)
        ->assertSet('treeStatus', 'That item is no longer in the tree.');

    Livewire::test(TrTree::class)
        ->call('moveTreeNode', trId('Home'), trId('Footer'), 0)
        ->assertSet('treeStatus', 'That item is no longer in the tree.');

    expect(TrNode::query()->find(trId('Footer'))->parent_id)->toBeNull()
        ->and(TrNode::query()->find(trId('Home'))->parent_id)->toBeNull();
});

it('ignores keys that are not keys', function (mixed $key, mixed $parent) {
    Livewire::test(TrTree::class)
        ->call('moveTreeNode', $key, $parent, 0)
        ->assertSet('treeStatus', '')
        ->assertSet('moves', []);
})->with([
    'array key' => [['1'], null],
    'empty key' => ['', null],
    'array parent' => ['1', ['2']],
]);

it('refuses a move over a tree that changed since it was drawn', function () {
    // The browser drew Team under About; someone has since moved it to the root.
    TrNode::query()->where('title', 'Team')->update(['parent_id' => null, 'position' => 9]);

    Livewire::test(TrTree::class)
        ->call('moveTreeNode', trId('Team'), trId('Contact'), 0, (string) trId('About'))
        ->assertSet('treeStatus', 'Someone changed the tree in the meantime. It has been reloaded.');

    expect(TrNode::query()->find(trId('Team'))->parent_id)->toBeNull()
        ->and(trChildren('Contact'))->toBe([]);
});

it('moves by keyboard step, worked out from the whole tree', function () {
    TrTree::$expandedDepth = 0;  // About is closed: its children still count

    $component = Livewire::test(TrTree::class);

    $component->call('moveTreeNodeBy', trId('Contact'), 'up', '');
    expect(trChildren(null))->toBe(['Home:1', 'Contact:2', 'About:3', 'Locked:4']);

    $component->call('moveTreeNodeBy', trId('Contact'), 'down', '');
    $component->call('moveTreeNodeBy', trId('Contact'), 'indent', '');
    expect(trChildren('About'))->toBe(['Team:1', 'History:2', 'Contact:3'])
        // The parent it went into opens, so the user sees where it went.
        ->and($component->get('treeToggled'))->toBe([(string) trId('About')]);

    $component->call('moveTreeNodeBy', trId('Jobs'), 'outdent', (string) trId('Team'));
    expect(trChildren('About'))->toBe(['Team:1', 'Jobs:2', 'History:3', 'Contact:4']);

    // Nowhere to go: first up, last down, a root out, a first child in.
    foreach ([['Home', 'up'], ['Locked', 'down'], ['Home', 'outdent'], ['Team', 'indent'], ['Home', 'sideways']] as [$title, $step]) {
        $component->call('moveTreeNodeBy', trId($title), $step);
    }

    $component->call('moveTreeNodeBy', ['x'], 'up');

    expect(trChildren(null))->toBe(['Home:1', 'About:2', 'Locked:3']);
});

it('hands the write to the tree\'s MovesTreeNodes, so a nested set can take it over', function () {
    $mover = new class implements MovesTreeNodes
    {
        public ?TreeMove $move = null;

        public function move(TreeMove $move): void
        {
            $this->move = $move;
        }
    };

    TrTree::$mover = $mover;

    Livewire::test(TrTree::class)->call('moveTreeNode', trId('Contact'), trId('About'), 1, '');

    $move = $mover->move;

    expect($move)->toBeInstanceOf(TreeMove::class)
        ->and($move->record->title)->toBe('Contact')
        ->and($move->parent->title)->toBe('About')
        ->and($move->parentKey())->toBe((string) trId('About'))
        ->and($move->position)->toBe(1)
        ->and($move->reparents())->toBeTrue()
        ->and($move->siblings)->toBe([(string) trId('Team'), (string) trId('Contact'), (string) trId('History')])
        ->and($move->after())->toBe((string) trId('Team'))
        ->and($move->before())->toBe((string) trId('History'))
        ->and($move->previousParent)->toBeNull()
        ->and($move->previousSiblings)->toBe([(string) trId('Home'), (string) trId('About'), (string) trId('Locked')])
        // Nothing written: the mover is the write.
        ->and(TrNode::query()->find(trId('Contact'))->parent_id)->toBeNull();
});

it('resolves a mover given as a class name through the container', function () {
    expect(Tree::make()->moveUsing(AdjacencyList::class)->getMover())
        ->toBeInstanceOf(AdjacencyList::class);
});

it('saves the moved node as a model, and its siblings one by one when the model is observed', function () {
    $saved = [];
    TrNode::saved(function (TrNode $node) use (&$saved) {
        $saved[] = $node->title;
    });

    Livewire::test(TrTree::class)->call('moveTreeNode', trId('Locked'), null, 0, '');

    expect($saved)->toBe(['Locked', 'Home', 'About', 'Contact'])
        ->and(trChildren(null))->toBe(['Locked:1', 'Home:2', 'About:3', 'Contact:4']);
});

it('renders an empty tree as an empty state', function () {
    TrNode::query()->delete();

    expect(Livewire::test(TrTree::class)->html())
        ->toContain('Nothing here yet.')
        ->not->toContain('role="tree"');
});

it('needs a model', function () {
    Tree::make()->getQuery();
})->throws(TreeConfigurationException::class);

it('reads the order column from the config by default and a label of its own', function () {
    config()->set('wire-sortable.order_column', 'rank');

    expect(Tree::make()->getOrderColumn())->toBe('rank')
        ->and(Tree::make()->getLabel())->toBeNull()
        ->and(Tree::make()->getParentColumn())->toBe('parent_id')
        ->and(Tree::make()->parentColumn('owner_id')->getParentColumn())->toBe('owner_id')
        ->and(Tree::make()->maxDepth(0)->getMaxDepth())->toBe(1)
        ->and(Tree::make()->expandedDepth(-1)->getExpandedDepth())->toBe(0)
        ->and(Tree::make()->reorderable(false)->isReorderable())->toBeFalse()
        ->and(Tree::make()->nodeDescription(null)->descriptionOf(new TrNode))->toBeNull()
        ->and(Tree::make()->urlOf(new TrNode))->toBeNull();
});

describe('TreeStructure', function () {
    it('draws a node whose parent is outside the set, and a loop already in the column, at the root', function () {
        $tree = TreeStructure::fromPairs([1 => null, 2 => 99, 3 => 4, 4 => 3, 5 => 3]);

        expect($tree->childrenOf(null))->toBe(['1', '2', '3'])
            ->and($tree->parentOf(2))->toBeNull()
            ->and($tree->childrenOf(3))->toBe(['4', '5'])
            ->and($tree->childrenOf(4))->toBe([])
            ->and($tree->keys())->toBe(['1', '2', '3', '4', '5'])
            ->and($tree->heightOf(3))->toBe(1)
            ->and($tree->depthOf(5))->toBe(1)
            ->and($tree->contains(3, 5))->toBeTrue()
            ->and($tree->contains(5, 3))->toBeFalse()
            ->and($tree->has(null))->toBeFalse()
            ->and(TreeStep::Up->target($tree, 99))->toBeNull();
    });
});

it('allows every move when the host does not guard', function () {
    $host = new class extends Component
    {
        use WithTree;

        public function tree(Tree $tree): Tree
        {
            return $tree->model(TrNode::class)->orderColumn('position');
        }

        public function render(): string
        {
            return '<div></div>';
        }
    };

    $host->moveTreeNode(trId('Home'), trId('Locked'), 0, '');

    expect(trChildren('Locked'))->toBe(['Home:1']);
});

it('refuses, when called directly, a node or a parent outside the tree', function (string $node, ?string $parent) {
    trSeed(['Footer' => null], 'footer');

    $tree = Tree::make()->model(TrNode::class)->query(fn ($query) => $query->where('menu', 'main'))->orderColumn('position');

    app(MoveTreeNode::class)->execute(
        $tree,
        TrNode::query()->find(trId($node)),
        $parent === null ? null : TrNode::query()->find(trId($parent)),
        0,
    );
})->with([
    'node outside' => ['Footer', null],
    'parent outside' => ['Home', 'Footer'],
])->throws(TreeMoveException::class, 'is not a node of this tree');
