<?php

declare(strict_types=1);

namespace NyonCode\WireForms\Concerns;

use Illuminate\Validation\ValidationException;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\Runtime\StaleModelException;
use NyonCode\WireForms\Support\Autosave\AutosaveStatus;

/**
 * Save a form by itself, a moment after the person stops typing, without
 * overwriting a record somebody else changed in the meantime.
 *
 * The browser half is `wireAutosave` (`wire-forms::partials.autosave`): it
 * compares the form's state with what was last saved — the same comparison
 * `wireUnsavedChanges` warns with — and calls {@see autosave()} once the state
 * has differed and then stayed still for the configured delay. Nothing is sent
 * for a form that did not change.
 *
 * What a save *is* stays the host's: {@see performAutosave()} is abstract,
 * because only the host knows whether the person may save, which form, and
 * whether a save should redirect (an autosave should not). The validation and
 * the transaction are the save's own; this adds nothing to them. The only thing
 * it changes is the "saved" notification, which an autosave does not send.
 *
 * **The lock is the form's.** A form saved this way should use
 * {@see Form::optimisticLock()}: the version check then runs inside the save's
 * own transaction under `lockForUpdate()`, and every save of this page — the
 * autosave and the host's own button — moves the baseline. A save that meets a
 * newer version throws {@see StaleModelException}; here it is answered as
 * {@see AutosaveStatus::Conflict}, with the form's conflict error on the form,
 * instead of reaching the browser as an exception. Autosaving without the lock
 * writes last-wins, exactly as the host's own save would.
 */
trait InteractsWithAutosave
{
    /**
     * Write the form's current state — normally `$this->form->save()` after the
     * host's own authorisation. Throw a ValidationException as a save does.
     */
    abstract protected function performAutosave(): void;

    /**
     * Called by the browser. Answers what happened, as data the page shows.
     *
     * @return array{status: string}
     */
    public function autosave(): array
    {
        $this->silenceAutosaveNotifications();

        try {
            $this->performAutosave();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return ['status' => AutosaveStatus::Invalid->value];
        } catch (StaleModelException $e) {
            // The error a conflicting save puts on the form anyway, placed by
            // the same hook (WithForms::exceptionWithForms()).
            if (method_exists($this, 'exceptionWithForms')) {
                $this->exceptionWithForms($e, static fn (): null => null);
            }

            $this->autosaveConflicted($e);

            return ['status' => AutosaveStatus::Conflict->value];
        }

        $this->resetErrorBag();

        return ['status' => AutosaveStatus::Saved->value];
    }

    /**
     * A save that happens every few seconds by itself is not news: the forms of
     * this request send no "saved" notification (the indicator says it). Forms
     * are built once per request, so the host's own save on the next request
     * notifies as before.
     */
    private function silenceAutosaveNotifications(): void
    {
        if (! method_exists($this, 'getForms') || ! method_exists($this, 'resolveForm')) {
            return;
        }

        foreach ($this->getForms() as $name) {
            $this->resolveForm($name)->disableSuccessNotification();
        }
    }

    /**
     * Called when an autosave meets a newer version. Nothing was written; set
     * whatever the page renders for it here — a banner, a "load theirs" action.
     */
    protected function autosaveConflicted(StaleModelException $e): void {}

    /**
     * The configuration the `wireAutosave` controller is given.
     *
     * @param  int  $delay  Milliseconds of stillness after a change before it is sent (at least 250).
     * @param  string  $path  The form's state path, as `wireUnsavedChanges` takes it.
     * @param  string  $saveMethod  The host's own save action: its success moves the baseline too.
     * @return array{path: string, method: string, saveMethod: string, delay: int}
     */
    public function autosaveConfig(int $delay = 2000, string $path = 'data', string $saveMethod = 'save'): array
    {
        return ['path' => $path, 'method' => 'autosave', 'saveMethod' => $saveMethod, 'delay' => max(250, $delay)];
    }
}
