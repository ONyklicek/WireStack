<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Console;

use Illuminate\Console\Command;
use NyonCode\WireBoost\Contracts\SupportsGuidelines;
use NyonCode\WireBoost\Contracts\SupportsMcp;
use NyonCode\WireBoost\Contracts\SupportsSkills;
use NyonCode\WireBoost\Exceptions\InvalidProjectRootException;
use NyonCode\WireBoost\Install\AgentRegistry;
use NyonCode\WireBoost\Install\GuidelineComposer;
use NyonCode\WireBoost\Install\McpInstaller;
use NyonCode\WireBoost\Install\ProjectRootResolver;
use NyonCode\WireBoost\Install\SkillInstaller;
use Symfony\Component\Console\Attribute\AsCommand;

use function Laravel\Prompts\multiselect;

#[AsCommand(name: 'wire-boost:install', description: 'Configure AI agents with the WireStack Boost MCP server, guidelines and skills.')]
class InstallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'wire-boost:install
        {--agent=* : Agent keys to configure (claude, codex, cursor, gemini, vscode, junie)}
        {--path= : The project root to write into; detected when omitted}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Configure AI agents with the WireStack Boost MCP server, guidelines and skills.';

    /**
     * Execute the console command.
     */
    public function handle(AgentRegistry $registry, McpInstaller $mcp, ProjectRootResolver $roots): int
    {
        try {
            $root = $roots->resolve($this->pathOption());
        } catch (InvalidProjectRootException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $keys = $this->selectedKeys($registry);

        if ($keys === []) {
            $this->components->warn('No agents selected.');

            return self::SUCCESS;
        }

        $this->components->info($root->describe());

        $base = $root->path;
        $guidelines = GuidelineComposer::default($root);
        $skills = SkillInstaller::default($root);

        foreach ($keys as $key) {
            $agent = $registry->get($key);

            if ($agent === null) {
                $this->components->warn("Unknown agent [{$key}].");

                continue;
            }

            $this->components->info("Configuring {$agent->name()}…");

            if ($agent instanceof SupportsMcp) {
                $this->components->task('MCP server', fn (): bool => (bool) $mcp->install($agent, $root));
            }

            if ($agent instanceof SupportsGuidelines) {
                $this->components->task('Guidelines', function () use ($guidelines, $agent, $base): bool {
                    $guidelines->installInto($agent->guidelinesPath($base));

                    return true;
                });
            }

            if ($agent instanceof SupportsSkills) {
                $this->components->task('Skills', fn (): bool => $skills->install($agent->skillsPath($base)) !== []);
            }
        }

        return self::SUCCESS;
    }

    private function pathOption(): ?string
    {
        $path = $this->option('path');

        return is_string($path) ? $path : null;
    }

    /**
     * @return array<int, string>
     */
    private function selectedKeys(AgentRegistry $registry): array
    {
        /** @var array<int, string> $option */
        $option = (array) $this->option('agent');

        if ($option !== []) {
            return $option;
        }

        /** @var array<int, string> $selected */
        $selected = multiselect(
            label: 'Which agents should WireStack Boost configure?',
            options: $registry->options(),
        );

        return $selected;
    }
}
