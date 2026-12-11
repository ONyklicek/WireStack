<?php

declare(strict_types=1);

namespace NyonCode\WireModuleMedia\Support;

use NyonCode\WireModuleMedia\Enums\TenantAssignment;

/**
 * Which tenant each folder without one belongs to, judged by what is in it.
 *
 * A folder is a row files point at, so it has no owner of its own to ask: it
 * belongs where its files do. The rules, for a folder that has no tenant:
 *
 *  1. **Its whole subtree is read**, the files in it and in every folder below
 *     it. A file counts by the tenant it has, or the one this run gives it.
 *  2. A file in there that is still left without one — used across tenants, or
 *     undecided with no `--tenant` — leaves the folder too. Filing the folder
 *     somewhere now would decide that file's folder for it.
 *  3. Files of one tenant give the folder that tenant; files of several leave
 *     it, reported: no single tenant can have the folder without the others'
 *     files losing it.
 *  4. **An empty folder** follows its parent, so a branch is not split across
 *     tenants; a root-level one takes `--tenant`, or is left.
 *  5. A folder whose parent is another tenant's, or was left, is left as well:
 *     the tenant would see it nowhere in its tree.
 *  6. **Two folders at one path in one tenant** is the composite unique index,
 *     and the second is reported rather than written into an error.
 *
 * Planned top-down, so a parent is decided before its children ask after it.
 * No queries: the action hands in what the database holds, which keeps the
 * rules testable on their own.
 */
final class FolderTenants
{
    /** @var array<int, array<int, int>> */
    private array $children = [];

    /** @var array<int, array{tenants: array<string, int|string>, undecided: int}> */
    private array $subtree = [];

    /**
     * @param  array<int, array{id: int, parent_id: int|null, path: string, tenant: int|string|null}>  $folders  every folder, of every tenant
     * @param  array<int, array{tenants: array<string, int|string>, undecided: int}>  $contents  per folder id, the files directly in it
     * @param  array<string, true>  $taken  `tenant\0path` of every folder that already has a tenant
     * @return array<int, AssignedTenant> one per folder without a tenant, top-down
     */
    public function plan(array $folders, array $contents, int|string|null $option, array $taken): array
    {
        $byId = [];
        $this->children = [];
        $this->subtree = [];

        foreach ($folders as $folder) {
            $byId[$folder['id']] = $folder;
        }

        foreach ($folders as $folder) {
            if ($folder['parent_id'] !== null && isset($byId[$folder['parent_id']])) {
                $this->children[$folder['parent_id']][] = $folder['id'];
            }
        }

        $final = [];
        $decided = [];

        foreach ($this->topDown($byId) as $id) {
            $folder = $byId[$id];

            if ($folder['tenant'] !== null) {
                $final[$id] = $folder['tenant'];

                continue;
            }

            [$reason, $tenant] = $this->decide($id, $contents, $folder['parent_id'] === null ? null : ($final[$folder['parent_id']] ?? null), $folder['parent_id'] !== null, $option);

            if ($reason->assigns()) {
                $key = $tenant."\0".$folder['path'];

                if (isset($taken[$key])) {
                    $reason = TenantAssignment::PathTaken;
                } else {
                    $taken[$key] = true;
                    $final[$id] = $tenant;
                }
            }

            $decided[] = new AssignedTenant(AssignedTenant::FOLDER, $id, $folder['path'], $reason, $tenant);
        }

        return $decided;
    }

    /**
     * @param  array<int, array{tenants: array<string, int|string>, undecided: int}>  $contents
     * @return array{0: TenantAssignment, 1: int|string|null}
     */
    private function decide(int $id, array $contents, int|string|null $parent, bool $hasParent, int|string|null $option): array
    {
        $inside = $this->subtreeOf($id, $contents);

        [$reason, $tenant] = match (true) {
            $inside['undecided'] > 0 => [TenantAssignment::HoldsUndecided, null],
            count($inside['tenants']) > 1 => [TenantAssignment::SpansTenants, null],
            count($inside['tenants']) === 1 => [TenantAssignment::ByContents, reset($inside['tenants'])],
            $parent !== null => [TenantAssignment::FromParent, $parent],
            ! $hasParent && $option !== null => [TenantAssignment::ByOption, $option],
            default => [$hasParent ? TenantAssignment::ParentElsewhere : TenantAssignment::Undecided, null],
        };

        if ($reason->assigns() && $hasParent && ($parent === null || (string) $parent !== (string) $tenant)) {
            return [TenantAssignment::ParentElsewhere, $tenant];
        }

        return [$reason, $tenant];
    }

    /**
     * What a folder and everything below it holds.
     *
     * @param  array<int, array{tenants: array<string, int|string>, undecided: int}>  $contents
     * @return array{tenants: array<string, int|string>, undecided: int}
     */
    private function subtreeOf(int $id, array $contents): array
    {
        if (isset($this->subtree[$id])) {
            return $this->subtree[$id];
        }

        $inside = $contents[$id] ?? ['tenants' => [], 'undecided' => 0];

        foreach ($this->children[$id] ?? [] as $child) {
            $below = $this->subtreeOf($child, $contents);
            $inside['tenants'] += $below['tenants'];
            $inside['undecided'] += $below['undecided'];
        }

        return $this->subtree[$id] = $inside;
    }

    /**
     * Every folder, parents before children. A folder whose parent is missing
     * is a root of its own. Each folder has one parent, so each is queued
     * once; a cycle no model method can make is never reached from a root.
     *
     * @param  array<int, array{id: int, parent_id: int|null, path: string, tenant: int|string|null}>  $byId
     * @return array<int, int>
     */
    private function topDown(array $byId): array
    {
        $queue = array_keys(array_filter($byId, static fn (array $folder): bool => $folder['parent_id'] === null || ! isset($byId[$folder['parent_id']])));
        $order = [];

        while ($queue !== []) {
            $id = array_shift($queue);
            $order[] = $id;

            foreach ($this->children[$id] ?? [] as $child) {
                $queue[] = $child;
            }
        }

        return $order;
    }
}
