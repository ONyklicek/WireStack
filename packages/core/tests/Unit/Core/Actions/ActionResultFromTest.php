<?php

declare(strict_types=1);

use Illuminate\Contracts\Support\Responsable;
use NyonCode\WireCore\Core\Actions\ActionContext;
use NyonCode\WireCore\Core\Actions\ActionPipeline;
use NyonCode\WireCore\Core\Actions\ActionResult;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
 * What an action callback's return value means — read in one place, so every
 * surface that runs a callback hands a file to the browser the same way.
 */

it('keeps a result the callback built itself', function () {
    $result = ActionResult::failure('No.');

    expect(ActionResult::from($result))->toBe($result);
});

it('reads a streamed or binary file response as a download', function () {
    $streamed = new StreamedResponse(fn () => null);
    $binary = new BinaryFileResponse(__FILE__);

    expect(ActionResult::from($streamed)->download)->toBe($streamed)
        ->and(ActionResult::from($streamed)->isSuccess())->toBeTrue()
        ->and(ActionResult::from($binary)->download)->toBe($binary);
});

it('reads a redirect response as a redirect', function () {
    $result = ActionResult::from(new RedirectResponse('https://example.test/done'));

    expect($result->shouldRedirect())->toBeTrue()
        ->and($result->redirect)->toBe('https://example.test/done')
        ->and($result->download)->toBeNull();
});

it('turns a Responsable into its response first', function () {
    $file = new StreamedResponse(fn () => null);
    $responsable = new class($file) implements Responsable
    {
        public function __construct(private StreamedResponse $file) {}

        public function toResponse($request): StreamedResponse
        {
            return $this->file;
        }
    };

    expect(ActionResult::from($responsable)->download)->toBe($file);
});

it('reads anything else as a plain success', function (mixed $returned) {
    $result = ActionResult::from($returned);

    expect($result->isSuccess())->toBeTrue()
        ->and($result->download)->toBeNull()
        ->and($result->shouldRedirect())->toBeFalse();
})->with([null, 'done', 42, [['a' => 1]]]);

it('carries a returned file out of the pipeline', function () {
    $file = new StreamedResponse(fn () => null);

    $result = (new ActionPipeline)->execute(new ActionContext, fn () => $file);

    expect($result->download)->toBe($file);
});
