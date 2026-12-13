<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Support\Autosave;

/**
 * What one autosave came to — the answer the browser's `wireAutosave`
 * controller shows, never an exception thrown into the page.
 */
enum AutosaveStatus: string
{
    /** The state was written. */
    case Saved = 'saved';

    /**
     * The record changed under this page since it last saved — another tab,
     * another person. Nothing was written; the page decides what to offer.
     */
    case Conflict = 'conflict';

    /** Validation failed. Nothing was written; the errors are on the form, as after a save. */
    case Invalid = 'invalid';
}
