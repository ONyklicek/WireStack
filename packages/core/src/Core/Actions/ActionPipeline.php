<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Core\Actions;

use Closure;
use NyonCode\WireCore\Core\Actions\Stages\ActionStage;
use NyonCode\WireCore\Core\Actions\Stages\AfterCallbacksStage;
use NyonCode\WireCore\Core\Actions\Stages\BeforeCallbacksStage;
use NyonCode\WireCore\Core\Actions\Stages\NotificationStage;
use NyonCode\WireCore\Core\Actions\Stages\RedirectStage;
use NyonCode\WireCore\Core\Actions\Stages\TransactionStage;

/**
 * Pipeline for action execution through stages.
 *
 * Each stage receives the context and a closure to call the next stage,
 * following the middleware pattern.
 */
final class ActionPipeline
{
    /**
     * @var array<callable|ActionStage>
     */
    private array $stages;

    /**
     * @param  array<callable|ActionStage>  $stages  Pipeline stages to execute
     */
    public function __construct(array $stages = [])
    {
        $this->stages = $stages;
    }

    /**
     * Add a stage to the pipeline.
     *
     * Returns a new instance (immutable builder pattern). A pipeline built with
     * no stages runs the defaults, so piping onto one appends to the defaults —
     * between them and the action — instead of replacing them.
     */
    public function pipe(callable|ActionStage $stage): self
    {
        $new = new self($this->resolveStages());
        $new->stages[] = $stage;

        return $new;
    }

    /**
     * Execute the pipeline with the given context and action.
     *
     * @param  ActionContext  $context  The action context
     * @param  Closure  $action  The main action closure to execute
     */
    public function execute(ActionContext $context, Closure $action): ActionResult
    {
        $stages = $this->resolveStages();

        $terminal = function (ActionContext $ctx) use ($action): ActionResult {
            return ActionResult::from($action($ctx));
        };

        $pipeline = array_reduce(
            array_reverse($stages),
            fn (Closure $next, callable|ActionStage $stage) => fn (ActionContext $ctx) => $stage instanceof ActionStage
                ? $stage->handle($ctx, $next)
                : $stage($ctx, $next),
            $terminal,
        );

        return $pipeline($context);
    }

    /**
     * Resolve the stages to use, applying defaults if none provided.
     *
     * The action itself runs at the pipeline's terminal (see {@see execute()}),
     * so the default stages only wrap it: the transaction (when the action
     * asked for one) around everything, before-callbacks guard/halt ahead of
     * it, and after-callbacks / notification / redirect post-process the result.
     *
     * @return array<callable|ActionStage>
     */
    private function resolveStages(): array
    {
        if ($this->stages !== []) {
            return $this->stages;
        }

        return [
            new TransactionStage,
            new BeforeCallbacksStage,
            new AfterCallbacksStage,
            new NotificationStage,
            new RedirectStage,
        ];
    }
}
