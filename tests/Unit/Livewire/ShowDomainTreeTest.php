<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Livewire;

use App\Livewire\ShowDomainTree;
use App\Models\DomainManager;
use App\Models\DomainTreeChildId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class ShowDomainTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_loading_children_builds_full_group_ids_from_child_ids(): void
    {
        $this->createRootDomain();
        DomainTreeChildId::query()->create(['domainid' => 'root.1', 'child_id' => 2]);
        DomainTreeChildId::query()->create(['domainid' => 'root.1', 'child_id' => 3]);
        $this->createDomain('root.1.2');
        $this->createDomain('root.1.3');

        Livewire::test(ShowDomainTree::class)
            ->call('loadChildren', ' root.1 ')
            ->assertSet('children', static fn (array $children): bool => ($children['root.1'] ?? null) === ['root.1.2', 'root.1.3']);
    }

    public function test_toggle_expands_and_collapses_a_domain_and_loads_its_children(): void
    {
        $this->createDomain('root.1');
        $this->createDomain('root.1.2');
        $this->createDomain('root.1.2.4');
        DomainTreeChildId::query()->create(['domainid' => 'root.1', 'child_id' => 2]);
        DomainTreeChildId::query()->create(['domainid' => 'root.1.2', 'child_id' => 4]);

        $component = Livewire::test(ShowDomainTree::class)
            ->call('toggle', 'root.1')
            ->assertSet('expanded', ['root.1'])
            ->assertSet('children', static fn (array $children): bool =>
                ($children['root.1'] ?? null) === ['root.1.2']
                && ($children['root.1.2'] ?? null) === ['root.1.2.4']
            );

        $component->call('toggle', 'root.1')
            ->assertSet('expanded', []);
    }

    public function test_loading_children_excludes_trashed_domains(): void
    {
        $this->createRootDomain();
        DomainTreeChildId::query()->create(['domainid' => 'root.1', 'child_id' => 2]);
        DomainTreeChildId::query()->create(['domainid' => 'root.1', 'child_id' => 3]);
        $this->createDomain('root.1.2');
        $this->createDomain('root.1.3', true);

        Livewire::test(ShowDomainTree::class)
            ->call('loadChildren', 'root.1')
            ->assertSet('children', static fn (array $children): bool =>
                ($children['root.1'] ?? null) === ['root.1.2']
            );
    }

    private function createDomain(string $domainId, bool $trashed = false): void
    {
        DomainManager::query()->create([
            'domainid' => $domainId,
            'userid' => 1,
            'm_type' => 'c',
            'bTrash' => $trashed,
            'cDate' => now(),
        ]);
    }

    private function createRootDomain(): void
    {
        DomainManager::query()->create([
            'domainid' => 'root.1',
            'userid' => 1,
            'm_type' => 'c',
            'cDate' => now(),
        ]);
    }
}
