<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Attributes;

use Attribute;
use NyonCode\WireCore\Foundation\Support\ServerOnlyCallGuard;

/**
 * Marks a public component method that PHP may call and the browser may not.
 *
 * Livewire exposes every public method a component (or one of its traits)
 * defines as a wire call. A good many of ours are public for a different
 * reason — a test macro, a job rebuilding the host, a debugging helper, an
 * entry point a validated wire method hands its checked data to — and answering
 * those from the browser skips whatever the real entry point checks first.
 *
 * The method stays public and keeps working from PHP. A wire call to it is
 * refused by {@see ServerOnlyCallGuard} exactly as an unknown method is.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class ServerOnly {}
