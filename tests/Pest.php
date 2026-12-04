<?php

declare(strict_types=1);

use NyonCode\Wire\Suite\Tests\TestCase as SuiteTestCase;
use NyonCode\Wire\Tests\TestCase;
use NyonCode\WireAdmin\Tests\TestCase as AdminTestCase;
use NyonCode\WireBoost\Tests\TestCase as BoostTestCase;
use NyonCode\WireCore\Tests\TestCase as CoreTestCase;
use NyonCode\WireForms\Tests\TestCase as FormsTestCase;
use NyonCode\WireModuleAudit\Tests\TestCase as ModuleAuditTestCase;
use NyonCode\WireModuleAuth\Tests\TestCase as ModuleAuthTestCase;
use NyonCode\WireModuleMedia\Tests\TestCase as ModuleMediaTestCase;
use NyonCode\WireModuleNotifications\Tests\TestCase as ModuleNotificationsTestCase;
use NyonCode\WireModuleSettings\Tests\TestCase as ModuleSettingsTestCase;
use NyonCode\WireModuleTenants\Tests\TestCase as ModuleTenantsTestCase;
use NyonCode\WireModuleUsers\Tests\TestCase as ModuleUsersTestCase;
use NyonCode\WirePanels\Tests\TestCase as PanelsTestCase;
use NyonCode\WireSortable\Tests\TestCase as SortableTestCase;
use NyonCode\WireTable\Tests\TestCase as TableTestCase;

/*
 * One throwaway `public/` for the whole run.
 *
 * PublishedAssets mirrors each package's `dist/` into `public_path('vendor/…')` the
 * first time a bundle resolves a URL, so tests write real files — and neither the
 * testbench skeleton inside `vendor/` nor the repo should collect them. One shared
 * directory rather than one per test: the mirror then runs once and every later test
 * finds it current, which is also what the production path does.
 */
$wirePublicPath = sys_get_temp_dir().'/wire-tests-public-'.getmypid();

register_shutdown_function(static function () use ($wirePublicPath): void {
    if (! is_dir($wirePublicPath)) {
        return;
    }

    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($wirePublicPath, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($entries as $entry) {
        $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
    }

    @rmdir($wirePublicPath);
});

uses()->beforeEach(function () use ($wirePublicPath): void {
    if (isset($this->app)) {
        $this->app->usePublicPath($wirePublicPath);
    }
})->in(__DIR__.'/Integration', __DIR__.'/../packages');

uses(TestCase::class)->in(__DIR__.'/Integration');

uses(SuiteTestCase::class)->in(
    __DIR__.'/../packages/suite/tests/Unit',
    __DIR__.'/../packages/suite/tests/Feature',
);

uses(SortableTestCase::class)->in(
    __DIR__.'/../packages/sortable/tests/Feature',
);

uses(CoreTestCase::class)->in(
    __DIR__.'/../packages/core/tests/Unit',
    __DIR__.'/../packages/core/tests/Feature',
);

uses(FormsTestCase::class)->in(
    __DIR__.'/../packages/forms/tests/Unit',
    __DIR__.'/../packages/forms/tests/Feature',
    __DIR__.'/../packages/forms/tests/Standalone',
);

uses(PanelsTestCase::class)->in(
    __DIR__.'/../packages/panels/tests/Unit',
    __DIR__.'/../packages/panels/tests/Feature',
);

uses(AdminTestCase::class)->in(
    __DIR__.'/../packages/admin/tests/Unit',
    __DIR__.'/../packages/admin/tests/Feature',
);

uses(ModuleAuthTestCase::class)->in(
    __DIR__.'/../packages/module-auth/tests/Unit',
    __DIR__.'/../packages/module-auth/tests/Feature',
    __DIR__.'/../packages/module-auth/tests/Browser',
);

uses(ModuleUsersTestCase::class)->in(
    __DIR__.'/../packages/module-users/tests/Unit',
    __DIR__.'/../packages/module-users/tests/Feature',
);
uses(ModuleMediaTestCase::class)->in(
    __DIR__.'/../packages/module-media/tests/Unit',
    __DIR__.'/../packages/module-media/tests/Feature',
);

uses(ModuleSettingsTestCase::class)->in(
    __DIR__.'/../packages/module-settings/tests/Unit',
    __DIR__.'/../packages/module-settings/tests/Feature',
);

uses(ModuleTenantsTestCase::class)->in(
    __DIR__.'/../packages/module-tenants/tests/Unit',
    __DIR__.'/../packages/module-tenants/tests/Feature',
);

uses(ModuleNotificationsTestCase::class)->in(
    __DIR__.'/../packages/module-notifications/tests/Unit',
    __DIR__.'/../packages/module-notifications/tests/Feature',
);

uses(ModuleAuditTestCase::class)->in(
    __DIR__.'/../packages/module-audit/tests/Unit',
    __DIR__.'/../packages/module-audit/tests/Feature',
);

uses(TableTestCase::class)->in(
    __DIR__.'/../packages/table/tests/Unit',
    __DIR__.'/../packages/table/tests/Feature',
    __DIR__.'/../packages/table/tests/Benchmarks',
);

// wire-boost requires Laravel 11+ (laravel/mcp). When the package is absent
// (e.g. the Laravel 10 CI matrix), skip its bindings instead of fataling.
if (class_exists(BoostTestCase::class)) {
    uses(BoostTestCase::class)->in(
        __DIR__.'/../packages/boost/tests/Unit',
        __DIR__.'/../packages/boost/tests/Feature',
    );
}

/**
 * Run `$callback` and assert it raised exactly the deprecation notice the
 * convention prescribes for a renamed method — `Old::method() is deprecated,
 * use New::method() instead` — returning whatever the callback returned so the
 * alias's own result can be asserted in the same breath.
 */
function expectDeprecation(callable $callback, string $old, ?string $new = null): mixed
{
    NyonCode\WireCore\Core\Support\Deprecation::enable();
    NyonCode\WireCore\Core\Support\Deprecation::reset();

    $messages = [];
    set_error_handler(static function (int $errno, string $message) use (&$messages): bool {
        $messages[] = $message;

        return true;
    }, E_USER_DEPRECATED);

    try {
        $result = $callback();
    } finally {
        restore_error_handler();
    }

    expect($messages)->not->toBeEmpty()
        ->and($messages[0])->toContain($old.'() is deprecated')
        ->and($messages[0])->toContain('v3.0');

    if ($new !== null) {
        expect($messages[0])->toContain('use '.$new.'() instead');
    }

    return $result;
}
