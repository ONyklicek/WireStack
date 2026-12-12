<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Laravel\Prompts\Key;
use Laravel\Prompts\Prompt;
use NyonCode\WireCore\Foundation\Setup\CommandSetupConsole;
use NyonCode\WireCore\Foundation\Setup\Contracts\SetupConsole;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/*
 * The setup console over a running Artisan command.
 *
 * Two paths, and the second one is the one that matters: with somebody at the
 * terminal every question goes through Laravel Prompts, and unattended nothing
 * may block — every method answers with its default without drawing anything.
 */

/**
 * @return array{0: Command, 1: BufferedOutput}
 */
function setupConsoleCommand(): array
{
    $command = new class extends Command
    {
        protected $name = 'setup-console:probe';
    };

    $buffer = new BufferedOutput;
    $command->setOutput(new OutputStyle(new ArrayInput([]), $buffer));

    return [$command, $buffer];
}

it('is the setup console a step is handed', function () {
    [$command] = setupConsoleCommand();

    expect(new CommandSetupConsole($command, true))->toBeInstanceOf(SetupConsole::class);
});

it('answers every question with its default when nobody is there', function () {
    [$command, $buffer] = setupConsoleCommand();
    $console = new CommandSetupConsole($command, false);

    expect($console->isInteractive())->toBeFalse()
        ->and($console->ask('Name?', 'Administrator'))->toBe('Administrator')
        ->and($console->ask('Name?'))->toBe('')
        ->and($console->secret('Password?'))->toBe('')
        ->and($console->confirm('Sure?', false))->toBeFalse()
        ->and($console->confirm('Sure?'))->toBeTrue()
        ->and($console->choose('Disk?', ['local' => 'Local', 's3' => 'S3'], 's3'))->toBe('s3')
        ->and($console->select('Which?', ['a' => 'A', 'b' => 'B'], ['b']))->toBe(['b'])
        ->and($buffer->fetch())->toBe('');
});

it('says what happened and what went wrong on the command output', function () {
    [$command, $buffer] = setupConsoleCommand();
    $console = new CommandSetupConsole($command, false);

    $console->note('Created the role.');
    $console->warn('The disk is not writable.');

    expect($buffer->fetch())
        ->toContain('Created the role.')
        ->toContain('The disk is not writable.');
});

it('asks a person through Laravel Prompts', function () {
    [$command] = setupConsoleCommand();
    $console = new CommandSetupConsole($command, true);

    Prompt::fake(['J', 'o', Key::ENTER]);
    expect($console->ask('Name?', 'Administrator'))->toBe('Jo');

    Prompt::fake([Key::ENTER]);
    expect($console->ask('Name?', 'Administrator'))->toBe('Administrator');

    Prompt::fake(['s', 'e', 'c', Key::ENTER]);
    expect($console->secret('Password?'))->toBe('sec');

    Prompt::fake([Key::LEFT, Key::ENTER]);
    expect($console->confirm('Sure?', false))->toBeTrue();

    Prompt::fake([Key::DOWN, Key::ENTER]);
    expect($console->choose('Disk?', ['local' => 'Local', 's3' => 'S3'], 'local'))->toBe('s3');

    Prompt::fake([Key::SPACE, Key::ENTER]);
    expect($console->select('Which?', ['a' => 'A', 'b' => 'B'], ['b']))->toEqualCanonicalizing(['a', 'b']);

    expect($console->isInteractive())->toBeTrue();
});

it('points Prompts back at its own terminal before every question', function () {
    [$command, $buffer] = setupConsoleCommand();
    $console = new CommandSetupConsole($command, true);

    // What an `Artisan::call(..., ['--no-interaction' => true])` leaves behind:
    // the output pointed elsewhere, and Prompts believing nobody is there.
    Prompt::fake([Key::LEFT, Key::ENTER]);
    Prompt::interactive(false);

    expect($console->confirm('Overwrite the theme?', false))->toBeTrue()
        ->and($buffer->fetch())->toContain('Overwrite the theme?');
});
