<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use NyonCode\WireCore\Foundation\Registration\DiscoveryCache;

/*
 * Discovery walks a folder on every boot. With the configuration cached — the
 * production shape, `php artisan optimize` — the result is kept beside it and
 * rescanned only when the configuration is cached again, which is what a deploy
 * (and `optimize:clear` followed by `optimize`) does. Without it nothing is kept,
 * so a class added while developing is found on the next request.
 */

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/wire-discovery-cache-'.bin2hex(random_bytes(4));
    mkdir($this->dir);
    $this->config = $this->dir.'/config.php';
    $this->store = $this->dir.'/wire-discovery.php';
    $this->scans = 0;
    $this->scan = function (): array {
        $this->scans++;

        return ['App\\Resources\\OrderResource'];
    };
});

afterEach(fn () => (new Filesystem)->deleteDirectory($this->dir));

it('scans every time while the configuration is not cached', function () {
    $cache = new DiscoveryCache(new Filesystem, $this->store, $this->config);

    $cache->remember('resources', $this->scan);
    $cache->remember('resources', $this->scan);

    expect($this->scans)->toBe(2)
        ->and(is_file($this->store))->toBeFalse();
});

it('keeps the result across boots once the configuration is cached', function () {
    file_put_contents($this->config, '<?php return [];');

    $first = (new DiscoveryCache(new Filesystem, $this->store, $this->config))->remember('resources', $this->scan);
    // A fresh instance is a fresh boot: what it reads came from the file.
    $second = (new DiscoveryCache(new Filesystem, $this->store, $this->config))->remember('resources', $this->scan);

    expect($this->scans)->toBe(1)
        ->and($second)->toBe($first)
        ->and($second)->toBe(['App\\Resources\\OrderResource']);
});

it('scans again once the configuration is cached again', function () {
    file_put_contents($this->config, '<?php return [];');
    touch($this->config, time() - 60);
    clearstatcache();

    (new DiscoveryCache(new Filesystem, $this->store, $this->config))->remember('resources', $this->scan);

    touch($this->config, time());
    clearstatcache();

    (new DiscoveryCache(new Filesystem, $this->store, $this->config))->remember('resources', $this->scan);

    expect($this->scans)->toBe(2);
});

it('keeps each key apart', function () {
    file_put_contents($this->config, '<?php return [];');
    $cache = new DiscoveryCache(new Filesystem, $this->store, $this->config);

    $cache->remember('resources', $this->scan);
    $dashboards = $cache->remember('dashboards', fn (): array => ['App\\Dashboards\\Main']);

    expect($dashboards)->toBe(['App\\Dashboards\\Main'])
        ->and((new DiscoveryCache(new Filesystem, $this->store, $this->config))->remember('resources', $this->scan))
        ->toBe(['App\\Resources\\OrderResource'])
        ->and($this->scans)->toBe(1);
});

it('rescans over a store it cannot read', function () {
    file_put_contents($this->config, '<?php return [];');
    file_put_contents($this->store, '<?php return "garbage";');

    $found = (new DiscoveryCache(new Filesystem, $this->store, $this->config))->remember('resources', $this->scan);

    expect($found)->toBe(['App\\Resources\\OrderResource'])
        ->and($this->scans)->toBe(1);
});
