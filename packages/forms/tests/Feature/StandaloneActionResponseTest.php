<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ActionHalt;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Concerns\WithActions;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
 * A file a standalone action returns reaches the browser — run at once, from
 * its modal, or on the run a confirmed halt resumes. Livewire sends a download
 * only from the return value of the method the browser called, and each of
 * these used to return nothing.
 */
class SarHost extends Component
{
    use WithActions;

    protected function actions(): array
    {
        $download = fn (string $name) => response()->streamDownload(function () use ($name): void {
            echo 'file:'.$name;
        }, $name.'.txt');

        return [
            Action::make('report')->action(fn () => $download('report')),

            Action::make('named')
                ->form([TextInput::make('name')->required()])
                ->action(fn (array $data) => $download($data['name'])),

            Action::make('guarded')
                ->before(function (bool $confirmed, Action $action): void {
                    if (! $confirmed) {
                        $action->halt()->heading('Sure?');
                    }
                })
                ->action(fn () => $download('guarded')),
        ];
    }

    /** A halt raised by a method, not an action: it resumes by name. */
    public function export(): void
    {
        $this->halt(ActionHalt::make()->heading('Export?'), then: 'exportConfirmed');
    }

    public function exportConfirmed(array $data, array $arguments): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo 'export';
        }, 'export.txt');
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

it('downloads the file an action run without a modal returns', function () {
    Livewire::test(SarHost::class)
        ->call('mountAction', 'report')
        ->assertFileDownloaded('report.txt', 'file:report');
});

it('downloads the file an action submitted from its modal returns', function () {
    Livewire::test(SarHost::class)
        ->call('mountAction', 'named')
        ->assertNoFileDownloaded()
        ->set('mountedActions.0.data.name', 'chosen')
        ->call('callMountedAction')
        ->assertHasNoErrors()
        ->assertFileDownloaded('chosen.txt', 'file:chosen');
});

it('downloads the file an action returns once its halt is confirmed', function () {
    Livewire::test(SarHost::class)
        ->call('mountAction', 'guarded')
        ->assertSet('mountedHalt.show', true)
        ->assertNoFileDownloaded()
        ->call('submitHaltModal')
        ->assertFileDownloaded('guarded.txt');
});

it('downloads the file a method resumed by name returns', function () {
    Livewire::test(SarHost::class)
        ->call('export')
        ->call('submitHaltModal')
        ->assertFileDownloaded('export.txt', 'export');
});
