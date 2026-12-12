---
title: Installation
order: 20
summary: Install the package and configure your AI agents with one command.
---

# Installation

Wire Boost is a development tool. Require it with `--dev`:

```bash
composer require nyoncode/wire-boost --dev
```

Then run the installer:

```bash
php artisan wire-boost:install
```

The installer asks which agents to configure and, for each one:

1. Registers the MCP server in the agent's config file (e.g. `.mcp.json`).
2. Merges the wireStack guidelines into the agent's guideline file (e.g. `CLAUDE.md`, `AGENTS.md`).
3. Installs the agent skills (e.g. into `.claude/skills/`).

The command is **idempotent** — re-run it any time. You can also target agents non-interactively:

```bash
php artisan wire-boost:install --agent=claude --agent=cursor
```

## Where the files go

The installer writes into the project the agents work in, and prints which
directory that is before it writes anything. It decides in this order:

1. `--path`, when given — relative to the directory you run the command in. A
   path that is not a directory is refused, rather than created.
2. The directory you run the command in, when it holds a `testbench.yaml` (or
   `testbench.yaml.dist`) and is not the application's base path. That is a
   package developed under Testbench: its base path is the skeleton in
   `vendor/orchestra/testbench-core/laravel`, where no agent looks and the next
   `composer update` deletes everything written.
3. The application's base path — every ordinary application, unchanged.

In a package, run it through Testbench and the files land in the package root:

```bash
vendor/bin/testbench wire-boost:install --agent=claude
vendor/bin/testbench wire-boost:install --agent=claude --path=../my-app
```

There the MCP entry starts the server with `php vendor/bin/testbench wire-boost:mcp`
instead of `php artisan wire-boost:mcp`, and the project's own guidelines and
skills are read from the package's `.ai/` directory. `wire-boost:update` takes
the same `--path` and finds the same root.

## Supported agents

| Agent | MCP | Guidelines | Skills |
|-------|:---:|:----------:|:------:|
| Claude Code (`claude`) | ✓ | ✓ | ✓ |
| Codex (`codex`) | ✓ | ✓ | |
| Cursor (`cursor`) | ✓ | ✓ | |
| Gemini CLI (`gemini`) | ✓ | ✓ | |
| GitHub Copilot / VS Code (`vscode`) | ✓ | ✓ | |
| Junie (`junie`) | | ✓ | ✓ |

## Keeping resources up to date

After upgrading your wire packages, refresh the generated guidelines and skills:

```bash
php artisan wire-boost:update
```

With no arguments it refreshes every agent that already has a guideline file; pass `--agent=<key>` to
target specific agents.

## Starting the MCP server

Agents launch the server for you via the config the installer writes. To start it manually:

```bash
php artisan wire-boost:mcp
```

This registers the server under the local handle `wire-boost` and delegates to Laravel MCP's
`mcp:start`. See [MCP Server & Tools](mcp-tools.md).

## Git

The generated files (`.mcp.json`, `CLAUDE.md`, `AGENTS.md`, skill directories) are safe to commit so
your team shares the same setup, or to add to `.gitignore` and regenerate per machine — both work
because `wire-boost:install` is idempotent.
