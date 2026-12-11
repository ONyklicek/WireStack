<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;
use NyonCode\WireBoost\Mcp\Tools\ApplicationInfo;
use NyonCode\WireBoost\Mcp\Tools\BrowserLogs;
use NyonCode\WireBoost\Mcp\Tools\DatabaseConnections;
use NyonCode\WireBoost\Mcp\Tools\DatabaseQuery;
use NyonCode\WireBoost\Mcp\Tools\DatabaseSchema;
use NyonCode\WireBoost\Mcp\Tools\DescribeComponentApi;
use NyonCode\WireBoost\Mcp\Tools\DescribeForm;
use NyonCode\WireBoost\Mcp\Tools\DescribeHooks;
use NyonCode\WireBoost\Mcp\Tools\DescribeInfolist;
use NyonCode\WireBoost\Mcp\Tools\DescribeModule;
use NyonCode\WireBoost\Mcp\Tools\DescribeResource;
use NyonCode\WireBoost\Mcp\Tools\DescribeTable;
use NyonCode\WireBoost\Mcp\Tools\FetchDoc;
use NyonCode\WireBoost\Mcp\Tools\GetAbsoluteUrl;
use NyonCode\WireBoost\Mcp\Tools\LastError;
use NyonCode\WireBoost\Mcp\Tools\ListArtisanCommands;
use NyonCode\WireBoost\Mcp\Tools\ListComponentTypes;
use NyonCode\WireBoost\Mcp\Tools\ListIcons;
use NyonCode\WireBoost\Mcp\Tools\ListRoutes;
use NyonCode\WireBoost\Mcp\Tools\ListWireComponents;
use NyonCode\WireBoost\Mcp\Tools\ReadLogEntries;
use NyonCode\WireBoost\Mcp\Tools\SearchDocs;
use NyonCode\WireBoost\Mcp\Tools\Tinker;
use NyonCode\WireBoost\Mcp\Tools\ValidateComponent;
use NyonCode\WireBoost\Mcp\Tools\WireConfig;

class WireBoostServer extends Server
{
    protected string $name = 'WireStack Boost';

    protected string $version = '1.0.0';

    protected string $instructions = <<<'MARKDOWN'
    WireStack Boost exposes tools for building applications with the wireStack ecosystem —
    fluent, Nova/Filament-style Livewire tables, forms and infolists.

    The stack is wire-core -> wire-forms -> wire-table -> wire-sortable, with two optional
    layers above it: wire-panels (resources, pages, navigation) and wire-admin (the layout
    and sidebar). Seven ready-made areas ship as their own packages — wire-module-auth, -users,
    -settings, -audit, -notifications, -media and -tenants — and wire-suite installs the lot with
    `php artisan wire:install`. Call `application-info` first: it reports which of these the
    application actually has, and an API from a package that is not installed does not exist.

    Before writing wire code:
    - `search-wire-docs` to find the relevant documentation section, then `fetch-wire-doc` with a
      result id to read it in full. The complete wireStack documentation is indexed, not a summary.
    - `list-component-types` and `describe-component-api` to discover available columns, fields,
      filters, actions, entries and widgets, their fluent methods and the values they accept.
    - `list-wire-components`, `describe-table`, `describe-form`, `describe-infolist` to inspect
      the components already present in the application.
    - `describe-resource` and `describe-module` for the owner layer above them — which entities
      are registered, the surfaces each declares, and which module brought them.
    - `list-icons` for valid icon names, `wire-config` for effective configuration.
    - `describe-hooks` for the hook listeners registered here — who changes a payload, and in
      what order — before adding one of your own.

    After writing or editing a wire component:
    - `validate-wire-component` to catch the faults that do not throw — an unknown color renders
      gray, an unregistered icon renders nothing, and a name the model cannot resolve renders an
      empty cell. A passing render test does not rule any of these out. It builds every action's
      modal form too; pass `record` for a view or edit page and `action` to check a single action.

    Prefer extending existing canonical concerns over inventing local variants, and render reusable
    markup from PHP (Htmlable) rather than ad-hoc Blade conditionals.
    MARKDOWN;

    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        ApplicationInfo::class,
        ListWireComponents::class,
        DescribeTable::class,
        DescribeForm::class,
        DescribeInfolist::class,
        DescribeResource::class,
        DescribeModule::class,
        DescribeHooks::class,
        ValidateComponent::class,
        ListComponentTypes::class,
        DescribeComponentApi::class,
        ListIcons::class,
        WireConfig::class,
        SearchDocs::class,
        FetchDoc::class,
        DatabaseSchema::class,
        DatabaseConnections::class,
        DatabaseQuery::class,
        LastError::class,
        ReadLogEntries::class,
        GetAbsoluteUrl::class,
        ListArtisanCommands::class,
        ListRoutes::class,
        Tinker::class,
        BrowserLogs::class,
    ];

    /** The identity reported to agents comes from `config('wire-boost.server')`. */
    protected function boot(): void
    {
        $this->name = (string) config('wire-boost.server.name', $this->name);
        $this->version = (string) config('wire-boost.server.version', $this->version);
    }
}
