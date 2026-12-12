<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Attributes;

use Attribute;
use NyonCode\WireCore\Foundation\Support\QueuedHostState;

/**
 * Marks a public component property a queued job carries to its worker.
 *
 * A worker rebuilds the component from its class, so anything the table's
 * query reads from the component has to travel with the job. What travels is
 * an allowlist ({@see QueuedHostState}): the properties `mount()` fills from
 * its parameters, and the ones marked with this. Nothing else — a token, a
 * half-typed form, personal data — leaves the request.
 *
 *   #[QueuedState]
 *   public int $warehouseId;
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class QueuedState {}
