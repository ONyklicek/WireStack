<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use NyonCode\WireBoost\Console\McpCommand;
use NyonCode\WireBoost\Install\AgentRegistry;
use NyonCode\WireBoost\Install\ProjectRootResolver;
use NyonCode\WireBoost\WireBoostServiceProvider;

beforeEach(function () {
    $this->base = sys_get_temp_dir().'/wire-boost-cmd-'.uniqid();
    mkdir($this->base, 0755, true);
    app()->setBasePath($this->base);

    // Started from the application itself. The suite runs from the monorepo
    // root, which holds a testbench.yaml: left to getcwd(), every install below
    // would write into the repository instead of the temporary application.
    app()->instance(ProjectRootResolver::class, new ProjectRootResolver($this->base, $this->base));
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->base));
});

it('configures a selected agent', function () {
    $this->artisan('wire-boost:install', ['--agent' => ['claude']])
        ->assertSuccessful();

    expect(is_file($this->base.'/.mcp.json'))->toBeTrue()
        ->and(is_file($this->base.'/CLAUDE.md'))->toBeTrue()
        ->and(is_file($this->base.'/.claude/skills/wire-table-development/SKILL.md'))->toBeTrue();

    expect(file_get_contents($this->base.'/CLAUDE.md'))->toContain('WireStack');
});

it('writes into an application\'s base path and says so', function () {
    $this->artisan('wire-boost:install', ['--agent' => ['claude']])
        ->expectsOutputToContain('Writing to ['.realpath($this->base).']')
        ->assertSuccessful();

    expect(json_decode((string) file_get_contents($this->base.'/.mcp.json'), true)['mcpServers']['wire-boost'])
        ->toBe(['command' => 'php', 'args' => ['artisan', 'wire-boost:mcp']]);
});

it('writes into the package it was started in under testbench', function () {
    $package = $this->base.'/package';
    mkdir($package);
    touch($package.'/testbench.yaml');
    mkdir($package.'/.ai/guidelines', 0755, true);
    file_put_contents($package.'/.ai/guidelines/house-rules.md', '# House rules of the package');

    app()->instance(ProjectRootResolver::class, new ProjectRootResolver($package, $this->base));

    $this->artisan('wire-boost:install', ['--agent' => ['claude']])
        ->expectsOutputToContain('a package under Testbench')
        ->assertSuccessful();

    expect(is_file($package.'/CLAUDE.md'))->toBeTrue()
        ->and(file_get_contents($package.'/CLAUDE.md'))->toContain('# House rules of the package')
        ->and(is_file($package.'/.claude/skills/wire-table-development/SKILL.md'))->toBeTrue()
        ->and(is_file($this->base.'/CLAUDE.md'))->toBeFalse()
        ->and(json_decode((string) file_get_contents($package.'/.mcp.json'), true)['mcpServers']['wire-boost'])
        ->toBe(['command' => 'php', 'args' => ['vendor/bin/testbench', 'wire-boost:mcp']]);

    $this->artisan('wire-boost:update')
        ->expectsOutputToContain('Refreshed Claude Code')
        ->assertSuccessful();
});

it('writes where --path points', function () {
    mkdir($this->base.'/elsewhere');

    $this->artisan('wire-boost:install', ['--agent' => ['claude'], '--path' => 'elsewhere'])
        ->expectsOutputToContain('as --path asked')
        ->assertSuccessful();

    $this->artisan('wire-boost:update', ['--path' => $this->base.'/elsewhere'])
        ->expectsOutputToContain('Refreshed Claude Code')
        ->assertSuccessful();

    expect(is_file($this->base.'/elsewhere/CLAUDE.md'))->toBeTrue()
        ->and(is_file($this->base.'/elsewhere/.mcp.json'))->toBeTrue()
        ->and(is_file($this->base.'/CLAUDE.md'))->toBeFalse();
});

it('refuses a --path that is not a directory', function (string $command) {
    $this->artisan($command, ['--agent' => ['claude'], '--path' => 'missing'])
        ->expectsOutputToContain('[missing] is not a directory')
        ->assertFailed();

    expect(is_dir($this->base.'/missing'))->toBeFalse();
})->with(['wire-boost:install', 'wire-boost:update']);

it('warns about an unknown agent', function () {
    $this->artisan('wire-boost:install', ['--agent' => ['bogus']])
        ->expectsOutputToContain('Unknown agent')
        ->assertSuccessful();
});

it('prompts to select agents when none are passed', function () {
    $options = (new AgentRegistry)->options();

    $this->artisan('wire-boost:install')
        ->expectsChoice('Which agents should WireStack Boost configure?', ['claude'], $options)
        ->assertSuccessful();

    expect(is_file($this->base.'/.mcp.json'))->toBeTrue();
});

it('warns when the prompt selects nothing', function () {
    $options = (new AgentRegistry)->options();

    $this->artisan('wire-boost:install')
        ->expectsChoice('Which agents should WireStack Boost configure?', [], $options)
        ->expectsOutputToContain('No agents selected')
        ->assertSuccessful();
});

it('refreshes guidelines and skills for a selected agent', function () {
    $this->artisan('wire-boost:update', ['--agent' => ['claude']])
        ->assertSuccessful();

    expect(is_file($this->base.'/CLAUDE.md'))->toBeTrue()
        ->and(is_file($this->base.'/.claude/skills/wire-core-development/SKILL.md'))->toBeTrue();
});

it('warns when there is nothing to refresh', function () {
    $this->artisan('wire-boost:update')
        ->expectsOutputToContain('No configured agents')
        ->assertSuccessful();
});

it('refreshes already-configured agents by default', function () {
    $this->artisan('wire-boost:install', ['--agent' => ['claude']])->assertSuccessful();

    $this->artisan('wire-boost:update')
        ->expectsOutputToContain('Refreshed')
        ->assertSuccessful();
});

it('delegates the mcp command to mcp:start', function () {
    $command = new class extends McpCommand
    {
        /** @var array<int, array{0: string, 1: array<string, mixed>}> */
        public array $calls = [];

        public function call($command, array $arguments = []): int
        {
            $this->calls[] = [$command, $arguments];

            return self::SUCCESS;
        }
    };

    expect($command->handle())->toBe(0)
        ->and($command->calls)->toBe([['mcp:start', ['handle' => 'wire-boost']]]);
});

it('registers the wire-boost mcp server', function () {
    expect(Mcp::getLocalServer('wire-boost'))->not->toBeNull();
});

it('names its server and the database tool in php artisan about', function (bool $query, string $state) {
    config()->set('wire-boost.server.name', 'Acme Boost');
    config()->set('wire-boost.tools.database_query', $query);

    $about = array_map(
        static fn (string|Closure $value): string => $value instanceof Closure ? $value() : $value,
        (new WireBoostServiceProvider(app()))->aboutData(),
    );

    expect($about)->toBe(['MCP server' => 'Acme Boost', 'Database query tool' => $state]);
})->with([
    'enabled' => [true, 'enabled'],
    'disabled' => [false, 'disabled'],
]);
