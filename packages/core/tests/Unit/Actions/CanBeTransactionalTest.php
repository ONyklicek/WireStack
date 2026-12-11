<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Core\Actions\ActionContext;
use NyonCode\WireCore\Core\Actions\ActionResult;
use NyonCode\WireCore\Core\Actions\Stages\TransactionStage;

class TxRecord extends Model
{
    protected $connection = 'ledger';
}

it('runs outside a transaction unless asked', function () {
    $action = Action::make('post');

    expect($action->runsInTransaction())->toBeFalse()
        ->and($action->resolveTransactionConnection(new TxRecord))->toBeNull();
});

it('opens the transaction on the named connection, else the record\'s, else the default', function () {
    expect(Action::make('a')->transaction(connection: 'audit')->resolveTransactionConnection(new TxRecord))->toBe('audit')
        ->and(Action::make('b')->transaction()->resolveTransactionConnection(new TxRecord))->toBe('ledger')
        ->and(Action::make('c')->transaction()->resolveTransactionConnection())->toBe('')
        ->and(Action::make('d')->transaction()->transaction(false)->runsInTransaction())->toBeFalse();
});

it('wraps the rest of the pipeline in a transaction only when the context asks', function () {
    $levels = [];
    $next = function (ActionContext $ctx) use (&$levels): ActionResult {
        $levels[] = DB::transactionLevel();

        return ActionResult::success();
    };

    $stage = new TransactionStage;
    $stage->handle(new ActionContext(actionName: 'x'), $next);

    $asked = new ActionContext(actionName: 'x');
    $asked->set('transaction', '');
    $stage->handle($asked, $next);

    expect($levels)->toBe([0, 1]);
});
