<?php

declare(strict_types=1);

namespace NyonCode\WireAdmin;

use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use NyonCode\LaravelPackageToolkit\Commands\InstallCommand;
use NyonCode\LaravelPackageToolkit\Packager;
use NyonCode\LaravelPackageToolkit\PackageServiceProvider;
use NyonCode\WireAdmin\Exceptions\AdminInstallException;
use NyonCode\WireAdmin\Install\BuildFrontend;
use NyonCode\WireAdmin\Install\InstallOutcome;
use NyonCode\WireAdmin\Install\InstallScaffold;
use NyonCode\WireAdmin\Livewire\NavigationPins;
use NyonCode\WireAdmin\Support\MenuMemory;
use NyonCode\WireAdmin\Support\RequestNavigation;
use NyonCode\WireCore\Core\Plugin\Hooks\PageMountingPayload;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Core\Resources\Navigation\NavigationMemory;
use NyonCode\WireCore\Core\Resources\Workspace;
use NyonCode\WireCore\Foundation\Assets\Bundle;
use NyonCode\WireCore\Foundation\Enums\Hook;
use NyonCode\WireCore\Foundation\Setup\SetupRegistry;

/**
 * The optional admin shell.
 *
 * The top of the graph — it requires `wire-panels` and everything under it, and
 * nothing requires it. That direction is the opt-in: three ADRs (0020, 0026,
 * 0027) held that the owner layer holds no shell, so an application installing
 * `wire-panels` for its pages and its routing macro keeps getting exactly that.
 * `composer require` is the only switch, and it needs no config key to turn off.
 *
 * Nothing here sets `livewire.component_layout`. Installing the package must not
 * be the same act as adopting its chrome — an application may want the sidebar
 * inside a layout of its own, and which layout a page renders in stays its
 * decision (ADR 0028 §2).
 *
 * What it ships is markup: `<x-wire-admin::layout>` and
 * `<x-wire-admin::sidebar>`, over the seams that already existed. There is no
 * `Panel` object and no registry — the shell reads {@see Workspace}, and
 * `vendor:publish` is how an application changes any of it.
 */
class WireAdminServiceProvider extends PackageServiceProvider
{
    public const ASSETS_PATH = __DIR__.'/../dist';

    /**
     * @throws \Exception
     */
    public function configure(Packager $packager): void
    {
        $packager
            ->name('WireAdmin')
            ->hasShortName('wire-admin')
            // The build this package's own installer writes instructions for:
            // it points Tailwind at `vendor/nyoncode` and defines `primary`,
            // and until something compiles them the shell renders with no
            // styling and no error anywhere.
            ->registeredPackage(function (): void {
                SetupRegistry::instance()->register(BuildFrontend::class);

                // The menu, built once a request for every part of the shell
                // that draws it — scoped, so it never outlives the request.
                $this->app->scoped(RequestNavigation::class);
            })
            ->bootedPackage(function (): void {
                // Class-based, the way core registers its own tags: the layout
                // and the sidebar both resolve services, and a component class
                // is where that belongs rather than in a Blade file.
                Blade::componentNamespace('NyonCode\\WireAdmin\\View', 'wire-admin');
                Bundle::serve('wire-admin', self::ASSETS_PATH);
                Livewire::component('wire-admin.nav-pins', NavigationPins::class);
                $this->rememberVisitedPages();
            })
            ->hasViews()
            // The menu's own controllers — the filter, and the keyboard and the
            // horizontal menu as they land. In the initial document through
            // `@wireStackScripts`, which the layout already carries: a menu
            // controller that arrived late would be the one bundle a cached
            // Back navigation initialises without (ADR 0024).
            ->hasAssets('dist', entries: [
                Bundle::make('wire-admin-navigation.js'),
            ])
            ->hasAssetFallback(Bundle::servedByRoute('wire-admin'))
            ->hasTranslations()
            // Brand only. Everything else the shell does is a slot, and this is
            // the one thing a slot cannot carry: the logo has to be known by the
            // sidebar, which an application does not render itself (ADR 0028 §1b
            // refuses a shell *object*, not a file naming an image).
            ->hasConfig()
            // A provider the consumer owns, the way Cashier and Fortify ship one:
            // it holds the single line that names the layout. Shipped as a .stub
            // so this package's own test suite, PHPStan and coverage never load a
            // template that references App\ classes.
            ->hasProviders(['../stubs/WireAdminServiceProvider.stub'])
            // `php artisan wire-admin:install` — the point at which an
            // application *asks* for the shell. The package itself still adopts
            // nothing on `composer require` (ADR 0028 §2); running this is a
            // different act, and it does the two things composer cannot: write
            // the application's own layout view, and register the provider that
            // names it.
            ->hasInstallCommand(function (InstallCommand $command): void {
                $command
                    ->publishConfig()
                    ->publishTranslations()
                    ->publishProviders()
                    ->afterInstallation(fn (InstallCommand $installer) => $this->scaffoldApplication($installer));
            })
            ->hasAbout();
    }

    /**
     * Write the three things that are the application's rather than the
     * package's, and say what happened to each.
     *
     * Never overwrites, so running the installer twice is safe. The layout is
     * allowed to abort the run — the toolkit deliberately does not wrap hooks in
     * a try/catch, and an installer that cannot write the one file the whole
     * feature hangs on should stop rather than print a summary.
     *
     * The other two are caught on purpose. An application that keeps its
     * providers somewhere else is not broken, it is a Laravel 10 application or
     * one with its own convention; an application whose stylesheet is not where
     * Laravel puts it is not broken either. Both get the line to add, as a
     * warning, and everything else this command did still stands.
     */
    protected function scaffoldApplication(InstallCommand $command): void
    {
        $scaffold = new InstallScaffold($this->app->basePath());

        $command->comment(match ($scaffold->layout()) {
            InstallOutcome::Created => '  ✅ Wrote resources/views/components/layouts/admin.blade.php',
            InstallOutcome::AlreadyPresent => '  ↩︎  resources/views/components/layouts/admin.blade.php already exists — left as it is',
        });

        try {
            $command->comment(match ($scaffold->stylesheetSources()) {
                InstallOutcome::Created => '  ✅ Pointed Tailwind at the packages'."'".' views in resources/css/app.css',
                InstallOutcome::AlreadyPresent => '  ↩︎  Tailwind already scans vendor/nyoncode',
            });
        } catch (AdminInstallException $e) {
            $command->warn('  ⚠️  '.$e->getMessage());
        }

        try {
            $command->comment(match ($scaffold->stylesheetBase()) {
                InstallOutcome::Created => '  ✅ Switched on the forms plugin and the class-based dark mode in resources/css/app.css',
                InstallOutcome::AlreadyPresent => '  ↩︎  The forms plugin and the dark variant are already there',
            });
        } catch (AdminInstallException $e) {
            $command->warn('  ⚠️  '.$e->getMessage());
        }

        try {
            $command->comment(match ($scaffold->formsPackage()) {
                InstallOutcome::Created => '  ✅ Added @tailwindcss/forms to package.json — the next npm install brings it',
                InstallOutcome::AlreadyPresent => '  ↩︎  @tailwindcss/forms is already in package.json',
            });
        } catch (AdminInstallException $e) {
            $command->warn('  ⚠️  '.$e->getMessage());
        }

        try {
            $command->comment(match ($scaffold->stylesheetPrimary()) {
                InstallOutcome::Created => '  ✅ Set `primary` to Tailwind blue in resources/css/app.css',
                InstallOutcome::AlreadyPresent => '  ↩︎  `primary` is already defined — left as it is',
            });
        } catch (AdminInstallException $e) {
            $command->warn('  ⚠️  '.$e->getMessage());
        }

        try {
            $command->comment(match ($scaffold->registerProvider()) {
                InstallOutcome::Created => '  ✅ Registered App\\Providers\\WireAdminServiceProvider in bootstrap/providers.php',
                InstallOutcome::AlreadyPresent => '  ↩︎  App\\Providers\\WireAdminServiceProvider is already registered',
            });
        } catch (AdminInstallException $e) {
            $command->warn('  ⚠️  '.$e->getMessage());
        }

        // Somewhere to land. An admin whose own address forwards to whichever
        // screen sorts first is what a clean install used to sign you in to —
        // see InstallScaffold::dashboard(). Written before it is registered, so
        // a failure to register still leaves the pair on disk with a message
        // saying what to do with them.
        $command->comment(match ($scaffold->dashboard()) {
            InstallOutcome::Created => '  ✅ Wrote app/Dashboards/OverviewDashboard.php and its page — the admin now opens on it',
            InstallOutcome::AlreadyPresent => '  ↩︎  app/Dashboards/OverviewDashboard.php or its page already exists — left as it is',
        });

        // Always asked, not only when the file was just written: the two halves
        // fail separately — a config that was not published yet leaves the pair
        // on disk and unregistered — and running the installer again is how that
        // is repaired. Idempotent, like every step here. Not asked when the
        // dashboard is not there to register: an application with a page of its
        // own under that name got no dashboard, and a registered class that does
        // not exist stops the application from booting.
        try {
            if (is_file(app_path('Dashboards/OverviewDashboard.php'))) {
                $command->comment(match ($scaffold->registerDashboard()) {
                    InstallOutcome::Created => '  ✅ Registered App\\Dashboards\\OverviewDashboard in config/wire-core.php',
                    InstallOutcome::AlreadyPresent => '  ↩︎  App\\Dashboards\\OverviewDashboard is already registered',
                });
            }
        } catch (AdminInstallException $e) {
            $command->warn('  ⚠️  '.$e->getMessage());
        }

        $command->comment('');
        $command->comment('  Your pages render in the shell as soon as they are routed:');
        $command->comment("  Route::wire('panel') in routes/web.php, or a panel entry of wire-core.routes.groups.");
    }

    /**
     * @return array<string, string>
     */
    public function aboutData(): array
    {
        return [
            'Navigation groups' => (string) count(app(Workspace::class)->navigation()),
        ];
    }

    /**
     * Put each page a person opens at the front of their recent list.
     *
     * On `page.mounting` — once per page, after it resolved its record — and
     * never from the sidebar: a GET that draws the menu must not write. A page
     * that does not dispatch the hook is not remembered, which is visible in the
     * list rather than silently wrong.
     */
    private function rememberVisitedPages(): void
    {
        $this->app->make(PluginManager::class)->hook(Hook::PageMounting, function (PageMountingPayload $payload): PageMountingPayload {
            $key = $payload->target?->key;
            $memory = new MenuMemory($this->app->make(NavigationMemory::class));

            // Not recorded at all while "Recent" is off: a list nobody is
            // shown is a write per page view for nothing.
            if ($key !== null && $memory->recent()) {
                $memory->memory()->remember($key, $payload->zone);
            }

            return $payload;
        });
    }
}
