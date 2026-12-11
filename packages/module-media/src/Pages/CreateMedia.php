<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Pages;

use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireModuleMedia\Actions\StoreUpload;
use NyonCode\WireModuleMedia\Models\Media;
use NyonCode\WireModuleMedia\Resources\MediaResource;
use NyonCode\WirePanels\Resources\Pages\CreatePage;

/**
 * An upload becomes a row.
 *
 * The file is already on the disk by the time this runs — that is `FileUpload`'s
 * job and this page does not repeat it. Making the row is
 * {@see StoreUpload::record()}'s, the same as for every other upload.
 *
 * **Written through `using()` rather than in `mutateDataBeforeSave()`**, and the
 * difference is the order of the save pipeline: mutation runs at step 2 and the
 * file fields dehydrate at step 2.5, so a mutation reads the *temporary* upload
 * and its path is not the stored one yet. `using()` is the persistence step, so
 * by then the value is the path the file actually has.
 */
class CreateMedia extends CreatePage
{
    protected static ?string $resource = MediaResource::class;

    /** Set by {@see save()} for the length of one request; never client state. */
    protected bool $freshUpload = false;

    /**
     * Refuse the save before the form runs it, when the file would have no tenant.
     *
     * Before, not inside `using()`: by then the file field has stored the upload,
     * and the path in the form's state is the client's to write — cleaning up
     * after a refusal there would delete whatever path it named. Asked here,
     * nothing has been stored and nothing has to be deleted.
     */
    public function save(): mixed
    {
        (new StoreUpload)->refuseWithoutTenant('data.path');

        $this->freshUpload = $this->holdsFreshUpload();

        return parent::save();
    }

    /**
     * Whether the file the save will hand on is one its field stores now.
     *
     * Read before the form dehydrates the field: a fresh upload is a temporary
     * file here, and the path it becomes is this request's own, which the
     * library may take back off the disk when it refuses or de-duplicates it.
     *
     * Anything else in the state is a path the client wrote, and this page only
     * ever uploads: a path would register a file already on the disk — another
     * tenant's, or one the library keeps — as a new row. It is refused. Nothing
     * at all is left to the field's own `required`.
     *
     * @throws ValidationException
     */
    protected function holdsFreshUpload(): bool
    {
        $state = $this->data['path'] ?? null;
        $first = is_array($state) ? reset($state) : $state;

        if ($first !== null && $first !== false && $first !== '' && ! $first instanceof TemporaryUploadedFile) {
            throw ValidationException::withMessages(['data.path' => __('validation.uploaded', ['attribute' => __('wire-module-media::messages.file')])]);
        }

        return $first instanceof TemporaryUploadedFile;
    }

    public function form(Form $form): Form
    {
        return parent::form($form)->using(function (array $data): Media {
            $disk = (string) config('wire-module-media.disk', 'public');

            // A file field dehydrates to a list even when it takes one file.
            $stored = $data['path'] ?? null;
            $path = is_array($stored) ? (string) (reset($stored) ?: '') : (string) $stored;

            // The same row a drop-zone upload makes — hashed, measured,
            // de-duplicated and thumbnailed. This page used to write its own
            // shorter row, so a file uploaded here never got a thumbnail
            // whatever `thumbnails` said.
            return (new StoreUpload)->record($disk, $path, (string) ($data['name'] ?? ''), owned: $this->freshUpload);
        });
    }
}
