<?php

declare(strict_types=1);

use NyonCode\WireBoost\Enums\ProjectRootOrigin;
use NyonCode\WireBoost\Exceptions\InvalidProjectRootException;
use NyonCode\WireBoost\Install\ProjectRoot;
use NyonCode\WireBoost\Install\ProjectRootResolver;

/*
 * Where wire-boost writes: --path, then a package under Testbench, then the
 * application's base path. Every writer asks this one class.
 */

beforeEach(function () {
    $this->dir = realpath(sys_get_temp_dir()).'/wire-boost-root-'.uniqid();
    mkdir($this->dir.'/app', 0755, true);
    mkdir($this->dir.'/package', 0755, true);
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->dir));
});

it('answers the base path for an application', function () {
    $root = (new ProjectRootResolver($this->dir.'/app', $this->dir.'/app'))->resolve();

    expect($root->path)->toBe($this->dir.'/app')
        ->and($root->origin)->toBe(ProjectRootOrigin::Application)
        ->and($root->isPackage())->toBeFalse();
});

it('answers the base path when the working directory has no testbench config', function () {
    $root = (new ProjectRootResolver($this->dir.'/package', $this->dir.'/app'))->resolve();

    expect($root->path)->toBe($this->dir.'/app')
        ->and($root->origin)->toBe(ProjectRootOrigin::Application);
});

it('answers the working directory for a package under testbench', function (string $config) {
    touch($this->dir.'/package/'.$config);

    $root = (new ProjectRootResolver($this->dir.'/package/', $this->dir.'/app'))->resolve();

    expect($root->path)->toBe($this->dir.'/package')
        ->and($root->origin)->toBe(ProjectRootOrigin::Testbench)
        ->and($root->isPackage())->toBeTrue()
        ->and($root->mcpLauncher())->toBe(['command' => 'php', 'args' => ['vendor/bin/testbench', 'wire-boost:mcp']])
        ->and($root->describe())->toContain('a package under Testbench');
})->with(['testbench.yaml', 'testbench.yaml.dist']);

it('does not mistake an application with a testbench config for a package', function () {
    touch($this->dir.'/app/testbench.yaml');
    touch($this->dir.'/app/artisan');

    $root = (new ProjectRootResolver($this->dir.'/app', $this->dir.'/app'))->resolve();

    expect($root->origin)->toBe(ProjectRootOrigin::Application)
        ->and($root->isPackage())->toBeFalse()
        ->and($root->mcpLauncher()['args'])->toBe(['artisan', 'wire-boost:mcp']);
});

it('answers an explicit path before anything it would detect', function () {
    touch($this->dir.'/package/testbench.yaml');
    $resolver = new ProjectRootResolver($this->dir.'/package', $this->dir.'/app');

    expect($resolver->resolve('../app')->path)->toBe($this->dir.'/app')
        ->and($resolver->resolve($this->dir.'/app')->origin)->toBe(ProjectRootOrigin::Option)
        ->and($resolver->resolve('')->origin)->toBe(ProjectRootOrigin::Testbench)
        ->and($resolver->resolve($this->dir.'/app')->describe())->toContain('as --path asked');
});

it('refuses an explicit path that is not a directory', function () {
    (new ProjectRootResolver($this->dir.'/app', $this->dir.'/app'))->resolve('nowhere');
})->throws(InvalidProjectRootException::class, '[nowhere] is not a directory');

it('reads the working directory and the base path itself when not given them', function () {
    $root = (new ProjectRootResolver)->resolve();

    expect($root->path)->not->toBe('');
});

it('joins paths inside the root', function () {
    $root = new ProjectRoot('/project');

    expect($root->path())->toBe('/project')
        ->and($root->path('.ai/skills'))->toBe('/project/.ai/skills')
        ->and($root->path('/CLAUDE.md'))->toBe('/project/CLAUDE.md')
        ->and($root->describe())->toBe('Writing to [/project].');
});
