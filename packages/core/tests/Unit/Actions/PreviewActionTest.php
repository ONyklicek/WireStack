<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\PreviewAction;
use NyonCode\WireCore\Foundation\Enums\PreviewDevice;
use NyonCode\WireCore\Foundation\View\RecordPreview;

/*
 * PreviewAction carries the frame's settings to RecordPreview and owns no
 * markup: what it decides is the URL (the application's, from a Closure that
 * gets the record), that a preview of nothing is not drawn, and that the
 * slide-over is read-only.
 */

class PaPost extends Model
{
    protected $guarded = [];
}

function paPost(int $id = 7): PaPost
{
    return (new PaPost)->forceFill(['id' => $id]);
}

it('is a read-only slide-over named preview', function () {
    $action = PreviewAction::make();

    expect($action)->toBeInstanceOf(Action::class)
        ->and($action->getName())->toBe('preview')
        ->and($action->getLabel())->toBe('Preview')
        ->and($action->isSlideOver())->toBeTrue()
        ->and($action->getModalWidth())->toBe('4xl')
        ->and($action->isReadOnlyModal())->toBeTrue()
        ->and(PreviewAction::make('peek')->getName())->toBe('peek');
});

it('is headed by its label, not by the confirmation default', function () {
    expect(PreviewAction::make()->getModalHeading())->toBe('Preview')
        ->and(PreviewAction::make()->label('Live view')->getModalHeading(paPost()))->toBe('Live view')
        ->and(PreviewAction::make()->modalHeading('Homepage')->getModalHeading())->toBe('Homepage');
});

it('hands the record to the URL closure, and renders that URL in the frame', function () {
    $action = PreviewAction::make()->previewUrl(fn (PaPost $record) => '/preview/posts/'.$record->getKey().'?signature=abc');

    expect($action->getPreviewUrl(paPost()))->toBe('/preview/posts/7?signature=abc');

    $html = $action->getModalContent(paPost())?->toHtml();

    expect($html)->toContain('data-testid="record-preview-frame"')
        ->toContain('src="/preview/posts/7?signature=abc"');
});

it('asks the closure nothing without a record, and a string URL everywhere', function () {
    $asked = 0;

    $closure = PreviewAction::make()->previewUrl(function () use (&$asked) {
        $asked++;

        return '/p';
    });

    expect($closure->getPreviewUrl())->toBeNull()
        ->and($asked)->toBe(0)
        ->and(PreviewAction::make()->previewUrl('/landing')->getPreviewUrl())->toBe('/landing');
});

it('is not drawn where there is nothing to preview', function () {
    $action = PreviewAction::make()->previewUrl(fn (PaPost $record) => $record->getKey() === 7 ? '/p/7' : null);

    expect($action->isHidden(paPost(7)))->toBeFalse()
        ->and($action->isHidden(paPost(8)))->toBeTrue()
        ->and(PreviewAction::make()->isHidden())->toBeTrue()
        ->and(PreviewAction::make()->previewUrl('')->isHidden())->toBeTrue()
        ->and(PreviewAction::make()->previewUrl('/p')->hidden()->isHidden())->toBeTrue()
        ->and(PreviewAction::make()->getModalContent(paPost()))->toBeNull();
});

it('carries every frame setting to the renderer', function () {
    $preview = PreviewAction::make()
        ->previewUrl('/p')
        ->devices([PreviewDevice::Desktop, 'mobile'])
        ->defaultDevice('mobile')
        ->sandbox(null)
        ->referrerPolicy('same-origin')
        ->frameTitle(fn (?PaPost $record) => 'Post '.$record?->getKey())
        ->frameHeight('50rem')
        ->refreshOn(['save', 'publish'])
        ->newTabLink(false)
        ->getRecordPreview(paPost());

    expect($preview)->toBeInstanceOf(RecordPreview::class)
        ->and($preview->devices)->toBe([PreviewDevice::Desktop, PreviewDevice::Mobile])
        ->and($preview->device)->toBe('mobile')
        ->and($preview->sandbox)->toBeNull()
        ->and($preview->referrerPolicy)->toBe('same-origin')
        ->and($preview->title)->toBe('Post 7')
        ->and($preview->height)->toBe('50rem')
        ->and($preview->refreshOn)->toBe(['save', 'publish'])
        ->and($preview->newTabLink)->toBeFalse();
});

it('defaults to the safe sandbox, no referrer and a reload on save', function () {
    $preview = PreviewAction::make()->previewUrl('/p')->frameTitle('Homepage')->getRecordPreview();

    expect($preview?->sandbox)->toBe(RecordPreview::DEFAULT_SANDBOX)
        ->and($preview?->referrerPolicy)->toBe('no-referrer')
        ->and($preview?->refreshOn)->toBe(['save'])
        ->and($preview?->title)->toBe('Homepage')
        ->and($preview?->devices)->toBe(PreviewDevice::cases());
});
