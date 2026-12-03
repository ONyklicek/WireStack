<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Actions\ModalFooterAction;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Concerns\WithActions;

/*
 * The action host's modal and halt state is public, because the browser binds
 * form fields into it. What the server decided — which action a frame is,
 * which record it acts on, which halt is pending and what it validates — must
 * not be the browser's to rewrite. A forged frame or halt is refused, and the
 * real flows keep working with the parts the browser is allowed to touch.
 */

class AsfRecord extends Model
{
    protected $table = 'asf_records';

    protected $guarded = [];

    public $timestamps = false;
}

class AsfHost extends Component
{
    use WithActions;

    /** @var array<int, string> */
    public array $log = [];

    public bool $allowed = true;

    public bool $footerAllowed = true;

    protected function actions(): array
    {
        return [
            Action::make('archive')
                ->action(function (bool $confirmed, array $data, callable $halt) {
                    if (! $confirmed) {
                        return $halt()
                            ->heading('Why?')
                            ->form([TextInput::make('reason')->required()])
                            ->validation(['reason' => 'required|min:3']);
                    }

                    $this->log[] = 'archived:'.($data['reason'] ?? '');
                }),

            Action::make('rename')
                ->form([TextInput::make('name')])
                ->authorizeUsing(fn () => $this->allowed)
                ->modalFooterActions([
                    ModalFooterAction::make('touch')->action(fn ($record) => $this->log[] = 'touch:'.($record?->getKey() ?? 'none')),
                    ModalFooterAction::make('guarded')
                        ->authorizeUsing(fn () => $this->footerAllowed)
                        ->action(fn () => $this->log[] = 'guarded'),
                    ModalFooterAction::make('ghost')->hidden()->action(fn () => $this->log[] = 'ghost'),
                    ModalFooterAction::make('frozen')->disabled()->action(fn () => $this->log[] = 'frozen'),
                ])
                ->action(fn ($record) => $this->log[] = 'rename:'.$record?->getKey()),

            Action::make('wipe')->action(fn () => $this->log[] = 'wipe'),

            Action::make('purge')
                ->form([TextInput::make('confirm')])
                ->authorizeUsing(fn () => false)
                ->action(fn () => $this->log[] = 'purge'),

            Action::make('parent')
                ->form([TextInput::make('x')])
                ->authorizeUsing(fn () => $this->allowed)
                ->registerActions([
                    Action::make('child')->action(fn () => $this->log[] = 'child'),
                ])
                ->action(fn () => null),
        ];
    }

    public function mountForRecord(string $name, int $id): void
    {
        $this->mountAction($name, ['record' => AsfRecord::find($id)]);
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-wire-actions::modal-host :component="$this" />
            </div>
        BLADE;
    }
}

beforeEach(function () {
    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    auth()->setUser(new GenericUser(['id' => 1]));

    Schema::create('asf_records', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    AsfRecord::insert([['id' => 1, 'name' => 'mine'], ['id' => 2, 'name' => 'theirs']]);
});

afterEach(fn () => Schema::dropIfExists('asf_records'));

// ─── Halts ───────────────────────────────────────────────────────────────────

it('refuses a halt whose rules the browser removed', function () {
    Livewire::test(AsfHost::class)
        ->call('mountAction', 'archive')
        ->set('mountedHalt.config.formValidation', [])
        ->set('actionModalHaltData.reason', 'x')
        ->call('submitHaltModal')
        ->assertSet('log', []);
});

it('refuses a halt the server never raised', function () {
    Livewire::test(AsfHost::class)
        ->set('mountedHalt', [
            'show' => true,
            'config' => ['heading' => 'Forged'],
            'actionName' => 'archive',
            'context' => ['skipBeforeOnConfirm' => true],
        ])
        ->call('submitHaltModal')
        ->assertSet('log', []);
});

it('refuses a halt pointed at another action', function () {
    Livewire::test(AsfHost::class)
        ->call('mountAction', 'archive')
        ->set('mountedHalt.actionName', 'wipe')
        ->set('actionModalHaltData.reason', 'long enough')
        ->call('submitHaltModal')
        ->assertSet('log', []);
});

it('confirms a real halt after the browser closed its dialog', function () {
    // The dialog's open flag is entangled; the browser flips it as it closes,
    // before the confirm arrives. That write is allowed and must not count as
    // tampering.
    Livewire::test(AsfHost::class)
        ->call('mountAction', 'archive')
        ->set('mountedHalt.show', false)
        ->set('actionModalHaltData.reason', 'superseded')
        ->call('submitHaltModal')
        ->assertSet('log', ['archived:superseded']);
});

// ─── Frames ──────────────────────────────────────────────────────────────────

it('refuses a frame whose record the browser swapped', function () {
    Livewire::test(AsfHost::class)
        ->call('mountForRecord', 'rename', 1)
        ->set('mountedActions.0.record.key', 2)
        ->call('callMountedAction')
        ->assertSet('log', []);
});

it('refuses a frame whose action the browser renamed', function () {
    Livewire::test(AsfHost::class)
        ->call('mountForRecord', 'rename', 1)
        ->set('mountedActions.0.name', 'wipe')
        ->call('callMountedAction')
        ->assertSet('log', []);
});

it('still submits an untouched frame, with what the browser typed', function () {
    Livewire::test(AsfHost::class)
        ->call('mountForRecord', 'rename', 1)
        ->set('mountedActions.0.data.name', 'new')
        ->call('callMountedAction')
        ->assertSet('log', ['rename:1']);
});

// ─── Footer actions ──────────────────────────────────────────────────────────

it('runs a footer action of a frame the user may still run', function () {
    Livewire::test(AsfHost::class)
        ->call('mountForRecord', 'rename', 1)
        ->call('callModalFooterAction', 'touch')
        ->assertSet('log', ['touch:1']);
});

it('refuses a footer action once its action is no longer authorized', function () {
    Livewire::test(AsfHost::class)
        ->call('mountForRecord', 'rename', 1)
        ->set('allowed', false)
        ->call('callModalFooterAction', 'touch')
        ->assertSet('log', []);
});

it('refuses a footer action that is hidden, disabled or not authorized', function (string $footer) {
    Livewire::test(AsfHost::class)
        ->set('footerAllowed', false)
        ->call('mountForRecord', 'rename', 1)
        ->call('callModalFooterAction', $footer)
        ->assertSet('log', []);
})->with(['guarded', 'ghost', 'frozen']);

it('draws only the footer actions the user may run, a disabled one inert', function () {
    $html = Livewire::test(AsfHost::class)
        ->set('footerAllowed', false)
        ->call('mountForRecord', 'rename', 1)
        ->html();

    expect($html)->toContain('modal-footer-action-touch')
        ->and($html)->not->toContain('modal-footer-action-guarded')
        ->and($html)->not->toContain('modal-footer-action-ghost')
        ->and($html)->toMatch('/<button(?=[^>]*\sdisabled\s)[^>]*data-testid="modal-footer-action-frozen"/s')
        ->and($html)->not->toContain('callModalFooterAction(&#039;frozen&#039;)');
});

// ─── Nested actions ──────────────────────────────────────────────────────────

it('does not mount a nested action whose parent the user may not run', function () {
    Livewire::test(AsfHost::class)
        ->set('allowed', false)
        ->call('mountAction', 'child')
        ->assertSet('log', []);
});

it('mounts a nested action whose parent the user may run', function () {
    Livewire::test(AsfHost::class)
        ->call('mountAction', 'child')
        ->assertSet('log', ['child']);
});
