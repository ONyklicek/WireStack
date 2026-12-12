<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia;

use Livewire\Livewire;
use NyonCode\LaravelPackageToolkit\Commands\InstallCommand;
use NyonCode\LaravelPackageToolkit\Packager;
use NyonCode\LaravelPackageToolkit\PackageServiceProvider;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Foundation\Assets\Bundle;
use NyonCode\WireCore\Foundation\Routing\RouteGroups;
use NyonCode\WireCore\Foundation\Setup\RoutesFile;
use NyonCode\WireCore\Foundation\Setup\SetupRegistry;
use NyonCode\WireCore\Foundation\View\PageChrome;
use NyonCode\WireModuleMedia\Console\AssignTenantCommand;
use NyonCode\WireModuleMedia\Console\MakeThumbnailsCommand;
use NyonCode\WireModuleMedia\Console\SyncUsageCommand;
use NyonCode\WireModuleMedia\Contracts\MakesThumbnails;
use NyonCode\WireModuleMedia\Install\LinkPublicDisk;
use NyonCode\WireModuleMedia\Install\RouteMediaFiles;
use NyonCode\WireModuleMedia\Livewire\MediaPicker;
use NyonCode\WireModuleMedia\Routing\MediaRoutes;
use NyonCode\WireModuleMedia\Support\GdThumbnailer;
use NyonCode\WireModuleMedia\Support\MediableKeys;
use NyonCode\WireModuleMedia\Support\MediaTenancy;

/** A module that arrives as a package; see wire-module-users for the shape. */
class WireModuleMediaServiceProvider extends PackageServiceProvider
{
    /** The editor's controller. This package's first and only JS (ADR 0024). */
    public const ASSETS_PATH = __DIR__.'/../dist';

    /**
     * @throws \Exception
     */
    public function configure(Packager $packager): void
    {
        $packager
            ->name('WireModuleMedia')
            ->hasShortName('wire-module-media')
            ->registeredPackage(function (): void {
                // GD by default, because most PHP builds have it and a fresh
                // installation should get thumbnails without installing
                // anything. `bind`, not `singleton`: an application that would
                // rather use Imagick, Intervention or a resizing CDN replaces
                // this in one line and nothing else here changes.
                $this->app->bind(MakesThumbnails::class, GdThumbnailer::class);

                // One per process, so whether the tenant column is migrated is
                // asked of the schema once rather than on every query.
                $this->app->singleton(MediaTenancy::class);

                // The same for whether `wire_mediables` holds string keys.
                $this->app->singleton(MediableKeys::class);

                $this->app->resolving(PluginManager::class, function (PluginManager $manager): void {
                    if (! $manager->has('media')) {
                        $manager->register(new MediaModule);
                    }
                });

                // Without the symlink every uploaded file is a 404 and nothing errors.
                SetupRegistry::instance()->register(LinkPublicDisk::class);
                SetupRegistry::instance()->register(RouteMediaFiles::class);

                // The file route, as a group the application places —
                // `Route::wire('media')`, which the step above writes, or a
                // config entry — never registered from here.
                RouteGroups::instance()->register(MediaRoutes::class);

                // Until it does, the group is placed through the framework's
                // own route file, as the route always was there. Before any
                // provider boots, because wire-core's boot is what reads it.
                $this->app->booting(static fn () => MediaRoutes::placeByDefault(RoutesFile::forApplication()));
            })
            ->hasViews()
            ->hasCommands([MakeThumbnailsCommand::class, SyncUsageCommand::class, AssignTenantCommand::class])
            ->bootedPackage(function (): void {
                // The picker, addressable by name so a Blade file can mount it
                // without importing a class from a package it does not require.
                Livewire::component('wire-media-picker', MediaPicker::class);

                // And rendered once per page by whatever draws the chrome. This
                // is the whole reason PageChrome exists: the shell sits above
                // this package and cannot name its views, and this package
                // cannot reach into the shell's layout.
                $this->app->make(PageChrome::class)->add('wire-module-media::picker-modal');

                Bundle::serve('wire-module-media', self::ASSETS_PATH);

                $this->publishOptionalMigrations();
            })
            ->hasAssets('dist', entries: [
                Bundle::make('wire-media-editor.js'),
            ])
            ->hasAssetFallback(Bundle::servedByRoute('wire-module-media'))
            ->hasConfig()
            ->hasMigrations()
            ->hasTranslations()
            ->hasInstallCommand(function (InstallCommand $command): void {
                $command
                    ->publishConfig()
                    ->publishMigrations()
                    ->afterInstallation(function (InstallCommand $installer): void {
                        $installer->comment('  ✅ The media library is registered as the `media` module');
                        $installer->comment('  • Run: php artisan migrate');

                        // The default disk is `public`, which is a symlink an
                        // application makes once and forgets — and until it does,
                        // every preview is a broken image.
                        if ((string) config('wire-module-media.disk', 'public') === 'public') {
                            $installer->comment('  • Run: php artisan storage:link (the public disk needs it)');
                        }
                    });
            })
            ->hasAbout();
    }

    /**
     * Migrations an application opts into, each under a tag of its own.
     *
     * Kept out of `database/migrations`, so neither the install command nor
     * `--tag=wire-module-media::migrations` publishes them, and published the
     * way the toolkit publishes the rest: timestamped once, and the same file
     * rewritten when the tag is published again.
     */
    private function publishOptionalMigrations(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $optional = new Packager;
        $optional->hasBasePath(__DIR__);

        $this->publishes(
            $optional->hasMigrations(['update_wire_mediables_table_string_morph_keys.php'], '../database/optional')->getMigrationPublishMapping(),
            $this->publishTagFormat('string-morph-keys'),
        );
    }

    /**
     * @return array<string, string>
     */
    public function aboutData(): array
    {
        return [
            'Media disk' => (string) config('wire-module-media.disk', 'public'),
        ];
    }
}
