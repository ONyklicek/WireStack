<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Laravel\Prompts\Key;
use Laravel\Prompts\Prompt;
use NyonCode\Wire\Install\CommandConsole;
use NyonCode\WireCore\Foundation\Setup\Contracts\SetupConsole;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/*
 * The console `wire:install` used to own, kept for code that still builds it.
 * It forwards to wire-core's `CommandSetupConsole`, so all this has to show is
 * that every method still arrives there.
 */

it('still works for code that constructs the old suite console', function () {
    $command = new class extends Command
    {
        protected $name = 'command-console:probe';
    };
    $buffer = new BufferedOutput;
    $command->setOutput(new OutputStyle(new ArrayInput([]), $buffer));

    $quiet = new CommandConsole($command, false);

    expect($quiet)->toBeInstanceOf(SetupConsole::class)
        ->and($quiet->isInteractive())->toBeFalse()
        ->and($quiet->ask('Name?', 'Administrator'))->toBe('Administrator')
        ->and($quiet->secret('Password?'))->toBe('')
        ->and($quiet->confirm('Sure?', false))->toBeFalse()
        ->and($quiet->choose('Disk?', ['local', 's3'], 's3'))->toBe('s3')
        ->and($quiet->select('Which?', ['a' => 'A', 'b' => 'B'], ['b']))->toBe(['b']);

    $quiet->note('Created the role.');
    $quiet->warn('The disk is not writable.');

    expect($buffer->fetch())->toContain('Created the role.')->toContain('The disk is not writable.');

    Prompt::fake(['J', 'o', Key::ENTER]);

    expect((new CommandConsole($command, true))->ask('Name?'))->toBe('Jo');
});
