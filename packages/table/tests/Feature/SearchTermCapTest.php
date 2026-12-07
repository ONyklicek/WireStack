<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Core\Query\Search\SearchConfig;
use NyonCode\WireCore\Core\Query\Search\SearchTermParser;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Services\TableQueryService;
use NyonCode\WireTable\Table;

/*
 * A search is split into words and every word becomes a clause per searchable
 * column, each with its own binding. Nothing bounded the words: a pasted page
 * of text became thousands of clauses, and past 65 535 bindings PostgreSQL
 * refuses the statement outright. The words beyond a cap are not searched.
 */
class StcRow extends Model
{
    protected $table = 'stc_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('stc_rows', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('city');
    });
});

afterEach(function () {
    Schema::dropIfExists('stc_rows');
});

it('searches no more words than the cap', function () {
    $table = Table::make()->model(StcRow::class)->searchable()->columns([
        TextColumn::make('name')->searchable(),
        TextColumn::make('city')->searchable(),
    ]);

    $term = implode(' ', array_map(fn (int $i): string => 'w'.$i, range(1, 5000)));
    $query = (new TableQueryService)->buildQuery(StcRow::query(), $table, search: $term);

    $max = SearchConfig::make()->getMaxTerms();

    expect(count($query->getBindings()))->toBeLessThanOrEqual($max * 2)
        ->and($query->getBindings())->toContain('%w1%')
        ->and($query->getBindings())->not->toContain('%w5000%');
});

it('takes the cap from configuration, or from the search config itself', function () {
    config()->set('wire-core.search.max_terms', 3);

    expect(app(SearchTermParser::class)->parse('a b c d e')->tokens)->toHaveCount(3)
        ->and(app(SearchTermParser::class)->parse('a b c d e', SearchConfig::make()->maxTerms(4))->tokens)->toHaveCount(4)
        ->and(app(SearchTermParser::class)->parse('a b c d e', SearchConfig::make()->maxTerms(0))->tokens)->toHaveCount(1);
});
