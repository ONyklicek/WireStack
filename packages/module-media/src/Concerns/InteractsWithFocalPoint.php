<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Concerns;

use Livewire\Attributes\Locked;
use NyonCode\WireModuleMedia\Livewire\MediaManager;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Support\MediaAccess;
use NyonCode\WireModuleMedia\ValueObjects\FocalPoint;

/**
 * Setting a picture's focal point from the library and from the picker.
 *
 * The screen half only: the range is {@see FocalPoint}'s to hold, and what a
 * new point remakes is {@see Media::setFocalPoint()}'s. What this adds is the
 * validation a form needs, and the one permission question.
 *
 * **The picker may set it, and that is deliberate.** The chooser refuses every
 * change to what is already in the library ({@see MediaManager::mayMutate()}),
 * and the focal point is the exception: it is chosen at the moment somebody
 * picks a hero image, it changes no byte of the original and no address, and
 * moving it back undoes it. It is still the policy's `update` on that file —
 * asked here per record, never skipped.
 */
trait InteractsWithFocalPoint
{
    /** The picture whose focal point is being set. Locked: only {@see focusOn()} sets it, after asking. */
    #[Locked]
    public ?int $focusingId = null;

    /** 0–1 across, as the number input or a click on the picture left it. */
    public mixed $focalX = null;

    /** 0–1 down. */
    public mixed $focalY = null;

    /** Open the focal point of one picture. */
    public function focusOn(int $id): void
    {
        $media = Media::findOrFail($id);

        if (! $media->isImage() || MediaAccess::denies('view', $media)) {
            $this->notifyError(__('wire-module-media::messages.not_allowed'));

            return;
        }

        $this->loadFocalPoint($media);
    }

    /** Load a picture the caller has already asked about. */
    protected function loadFocalPoint(Media $media): void
    {
        $this->resetValidation(['focalX', 'focalY']);
        $this->focusingId = (int) $media->getKey();
        $this->focalX = $media->focal_x;
        $this->focalY = $media->focal_y;
    }

    public function closeFocus(): void
    {
        $this->focusingId = null;
    }

    /** The picture being focused, asked again on every render. */
    public function focusing(): ?Media
    {
        $media = $this->focusingId === null ? null : Media::find($this->focusingId);

        return $media !== null && MediaAccess::allows('view', $media) ? $media : null;
    }

    public function saveFocalPoint(): void
    {
        $this->validate([
            'focalX' => ['nullable', 'numeric', 'between:0,1', 'required_with:focalY'],
            'focalY' => ['nullable', 'numeric', 'between:0,1', 'required_with:focalX'],
        ], attributes: [
            'focalX' => __('wire-module-media::messages.focal_x'),
            'focalY' => __('wire-module-media::messages.focal_y'),
        ]);

        $media = $this->focusing();

        if ($media === null || MediaAccess::denies('update', $media)) {
            $this->notifyError(__('wire-module-media::messages.not_allowed'));

            return;
        }

        $media->setFocalPoint(FocalPoint::fromColumns($this->focalX, $this->focalY));

        $this->notifySuccess(__('wire-module-media::messages.focal_point_saved'));
    }

    /** Forget the point: crops go back to the centre. */
    public function clearFocalPoint(): void
    {
        $this->focalX = null;
        $this->focalY = null;

        $this->saveFocalPoint();
    }
}
