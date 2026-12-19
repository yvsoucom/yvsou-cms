<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import type { ApiDomainGrant, ApiDomainMember, ApiMembershipStatus, ApiPermissions, ApiUser } from '../api';

type DomainViewRecord = {
  domainid: string;
  userid?: number;
  title?: string;
  original_title?: string;
  original_lang?: number | null;
  title_lang?: number | null;
  description?: string | null;
  dictionary_id?: number;
};
type DomainTreeNode = { title: string; domainid: string; depth: number; children: string[] };

defineProps<{
  domainTrashMode: boolean;
  domainRecords: DomainViewRecord[];
  trashedDomainRecords: { domainid: string; userid?: number }[];
  selectedDomain: string;
  selectedDomainRecord: DomainViewRecord | undefined;
  selectedTrashedDomainRecord: { domainid: string; userid?: number } | undefined;
  selectedDomainParentId: string;
  selectedDomainPermissions: ApiPermissions['domain'];
  permissionLoading: boolean;
  apiUser: ApiUser | null;
  domainAdministrationErrors: string[];
  membershipStatus: ApiMembershipStatus | null;
  domainMembers: ApiDomainMember[];
  membershipRequests: ApiDomainMember[];
  domainGrants: { users: ApiDomainGrant[]; groups: ApiDomainGrant[] };
  domainSearch: string;
  domainSearchResults: DomainViewRecord[];
  domainViewMode: 'search' | 'tree';
  tree: DomainTreeNode[];
  visibleTree: DomainTreeNode[];
  expandedDomainIds: Set<string>;
  canCreateChildDomain: boolean;
  canWriteContent: boolean;
  mayManageSelectedDomain: boolean;
  mayManageSelectedTrashedDomain: boolean;
  canReadMembership: boolean;
  canManageMembers: boolean;
  canManagePermissions: boolean;
  membershipBusy: boolean;
  grantsBusy: boolean;
  grantUserId: string;
  grantGroupId: string;
  hasChildren: (domainId: string) => boolean;
}>();

const emit = defineEmits<{
  'update:domain-search': [value: string];
  'update:domain-view-mode': [value: 'search' | 'tree'];
  'update:grant-user-id': [value: string];
  'update:grant-group-id': [value: string];
  'select-domain': [domainId: string];
  'select-trashed-domain': [domainId: string];
  'toggle-domain-node': [domainId: string];
  'show-active-domains': [];
  'show-trash': [];
  'create-child-domain': [];
  'create-post': [];
  'trash-domain': [];
  'restore-domain': [];
  'permanently-delete-domain': [];
  'join-domain': [];
  'leave-domain': [];
  'remove-member': [userId: number];
  'approve-member': [userId: number];
  'add-user-grant': [];
  'add-group-grant': [];
  'delete-grant': [payload: { type: 'user' | 'group'; grantId: number }];
}>();
</script>

<template>
  <div class="page-head">
    <div>
      <p class="eyebrow">WORKSPACE / STRUCTURE</p>
      <h1>Domain management</h1>
      <p class="muted">Find a domain by title, then add a subdirectory or publish content directly inside it.</p>
    </div>
  </div>

  <div class="domain-layout">
    <section class="panel">
      <div class="panel-head">
        <div><h2>Find a domain</h2><p>Search localized or original titles across all visible domains.</p></div>
        <div class="domain-mode">
          <button class="secondary" :class="{ active: domainViewMode === 'search' }" @click="emit('update:domain-view-mode', 'search')">Search</button>
          <button class="secondary" :class="{ active: domainViewMode === 'tree' }" @click="emit('update:domain-view-mode', 'tree')">Root tree</button>
        </div>
      </div>

      <template v-if="!domainTrashMode">
        <label v-if="domainViewMode === 'search'" class="search domain-search">⌕
          <input :value="domainSearch" placeholder="Search domain title or numeric ID..." @input="emit('update:domain-search', ($event.target as HTMLInputElement).value)" />
        </label>
        <template v-if="domainViewMode === 'search'">
          <p v-if="!domainSearch.trim()" class="empty">Enter a title to find a domain anywhere in the hierarchy.</p>
          <button v-for="item in domainSearchResults" :key="item.domainid" class="tree-node domain-result" :class="{ selected: selectedDomainRecord?.domainid === item.domainid }" @click="emit('select-domain', item.domainid)">
            <span>▰</span>
            <span class="domain-result-copy"><b>{{ item.title || item.original_title || ('Domain ' + item.domainid) }}</b><small>{{ item.original_title || item.title }} · {{ item.domainid }}</small></span>
            <span>→</span>
          </button>
          <p v-if="domainSearch.trim() && !domainSearchResults.length" class="empty">No visible domain matches this title.</p>
        </template>
        <template v-else>
          <div class="root-entry"><b>⌂ Root directory</b><small>Top-level domains</small></div>
          <div v-for="node in visibleTree" :key="node.domainid" class="tree-group" :style="{ marginLeft: (node.depth * 15) + 'px' }">
            <button class="tree-node" :class="{ selected: selectedDomainRecord?.domainid === node.domainid }" @click="emit('select-domain', node.domainid)">
              <span v-if="hasChildren(node.domainid)" class="tree-expander" @click.stop="emit('toggle-domain-node', node.domainid)">{{ expandedDomainIds.has(node.domainid) ? '▾' : '▸' }}</span>
              <span v-else>·</span><b>▰ {{ node.title }}</b><small class="domain-path">{{ node.domainid }}</small>
            </button>
          </div>
          <p v-if="!tree.length" class="empty">No active domains available.</p>
        </template>
      </template>
      <template v-else>
        <button v-for="domain in trashedDomainRecords" :key="domain.domainid" class="tree-node" :class="{ selected: selectedDomain === 'Domain ' + domain.domainid }" @click="emit('select-trashed-domain', domain.domainid)">
          <b>▰ Domain {{ domain.domainid }}</b><span class="status draft">Trash</span>
        </button>
        <p v-if="!trashedDomainRecords.length" class="empty">Trash is empty.</p>
      </template>
      <div class="admin-subsection">
        <div class="domain-mode">
          <button class="secondary" :class="{ active: !domainTrashMode }" @click="emit('show-active-domains')">Active domains</button>
          <button class="secondary" :class="{ active: domainTrashMode }" @click="emit('show-trash')">Trash</button>
        </div>
      </div>
    </section>

    <section class="panel">
      <div class="panel-head">
        <div>
          <p class="eyebrow">SELECTED DOMAIN</p>
          <h2>{{ selectedDomainRecord?.title || selectedDomain }}</h2>
          <p v-if="selectedDomainRecord?.description" class="muted">{{ selectedDomainRecord.description }}</p>
        </div>
        <span class="status" :class="domainTrashMode ? 'draft' : 'published'">{{ domainTrashMode ? 'Trashed' : 'Active' }}</span>
      </div>

      <dl class="details">
        <div><dt>Dictionary identity</dt><dd>{{ (domainTrashMode ? selectedTrashedDomainRecord?.domainid : selectedDomainRecord?.domainid) || '—' }}</dd></div>
        <div><dt>Original title</dt><dd>{{ selectedDomainRecord?.original_title || selectedDomainRecord?.title || '—' }}</dd></div>
        <div><dt>Original language ID</dt><dd>{{ selectedDomainRecord?.original_lang ?? '—' }}</dd></div>
        <div><dt>Parent domain</dt><dd>{{ selectedDomainParentId }}</dd></div>
        <div><dt>Access model</dt><dd>Creator + directory rights</dd></div>
      </dl>

      <dl v-if="selectedDomainPermissions" class="details">
        <div><dt>Read directory</dt><dd>{{ selectedDomainPermissions.read_directory ? 'Allowed' : 'Not allowed' }}</dd></div>
        <div><dt>Write directory</dt><dd>{{ selectedDomainPermissions.write_directory ? 'Allowed' : 'Not allowed' }}</dd></div>
        <div><dt>Add child</dt><dd>{{ selectedDomainPermissions.add_child ? 'Allowed' : 'Not allowed' }}</dd></div>
        <div><dt>Manage domain</dt><dd>{{ selectedDomainPermissions.manage_domain ? 'Allowed' : 'Not allowed' }}</dd></div>
        <div><dt>Manage members</dt><dd>{{ selectedDomainPermissions.manage_members ? 'Allowed' : 'Not allowed' }}</dd></div>
        <div><dt>Manage permissions</dt><dd>{{ selectedDomainPermissions.manage_permissions ? 'Allowed' : 'Not allowed' }}</dd></div>
      </dl>
      <p v-else-if="apiUser && permissionLoading" class="muted">Loading effective domain permissions…</p>

      <div class="callout">
        <b>Permission boundary</b>
        <p>Directory write permission allows content operations inside this domain. Adding a child requires the separate child-domain permission. Domain lifecycle actions remain restricted to the creator unless the core explicitly grants an applicable capability.</p>
      </div>

      <div v-if="!domainTrashMode && selectedDomainRecord" class="domain-actions">
        <button v-if="canCreateChildDomain" class="primary" @click="emit('create-child-domain')">＋ Add subdirectory</button>
        <button v-if="canWriteContent" class="secondary" @click="emit('create-post')">＋ Post in this domain</button>
        <button v-if="mayManageSelectedDomain" class="secondary danger-outline" @click="emit('trash-domain')">Move to trash</button>
        <span v-if="apiUser && !canCreateChildDomain && !canWriteContent && !mayManageSelectedDomain" class="muted">No write or management operations are available for this domain.</span>
      </div>
      <div v-else-if="domainTrashMode" class="domain-actions">
        <button v-if="mayManageSelectedTrashedDomain" class="secondary" @click="emit('restore-domain')">Restore domain</button>
        <button v-if="mayManageSelectedTrashedDomain" class="secondary danger-outline" @click="emit('permanently-delete-domain')">Permanently delete</button>
        <span v-else class="muted">The core has not granted domain-management permission.</span>
      </div>

      <template v-if="apiUser && !domainTrashMode && selectedDomainRecord">
        <p v-if="domainAdministrationErrors.length" class="error" role="alert">{{ domainAdministrationErrors.join(' · ') }}</p>
        <section v-if="canReadMembership" class="admin-subsection">
          <div class="panel-head"><div><h3>Membership</h3><p>Membership and requests for this domain.</p></div></div>
          <p v-if="membershipStatus" class="muted">Your status: <b>{{ membershipStatus.state }}</b></p>
          <div v-if="membershipStatus?.state === 'not_a_member'" class="domain-actions">
            <button class="secondary" :disabled="membershipBusy" @click="emit('join-domain')">Join domain</button>
          </div>
          <div v-else-if="membershipStatus?.state === 'member'" class="domain-actions">
            <button class="secondary" :disabled="membershipBusy" @click="emit('leave-domain')">Leave domain</button>
          </div>
          <template v-if="canManageMembers">
            <h4>Members</h4>
            <div v-for="member in domainMembers" :key="member.id" class="grant-row">
              <span>{{ member.alias_name || member.name }} <small>#{{ member.id }}</small></span>
              <button class="link-button" :disabled="membershipBusy" @click="emit('remove-member', member.id)">Remove</button>
            </div>
            <h4>Pending requests</h4>
            <div v-for="member in membershipRequests" :key="member.id" class="grant-row">
              <span>{{ member.alias_name || member.name }} <small>#{{ member.id }}</small></span>
              <button class="link-button" :disabled="membershipBusy" @click="emit('approve-member', member.id)">Approve</button>
            </div>
            <p v-if="!domainMembers.length && !membershipRequests.length" class="muted">No members or pending requests were returned.</p>
          </template>
        </section>

        <section v-if="canManagePermissions" class="admin-subsection">
          <div class="panel-head"><div><h3>Permission grants</h3><p>Direct user and domain-group grants.</p></div></div>
          <label>User ID<input :value="grantUserId" inputmode="numeric" placeholder="Numeric user ID" @input="emit('update:grant-user-id', ($event.target as HTMLInputElement).value)" /></label>
          <button class="secondary" :disabled="grantsBusy" @click="emit('add-user-grant')">＋ Add user grant</button>
          <label>Group domain path<input :value="grantGroupId" placeholder="e.g. 12.34" @input="emit('update:grant-group-id', ($event.target as HTMLInputElement).value)" /></label>
          <button class="secondary" :disabled="grantsBusy" @click="emit('add-group-grant')">＋ Add group grant</button>
          <h4>User grants</h4>
          <div v-for="grant in domainGrants.users" :key="grant.id" class="grant-row">
            <span>User #{{ grant.userid }}</span>
            <button class="link-button" :disabled="grantsBusy" @click="emit('delete-grant', { type: 'user', grantId: grant.id })">Remove</button>
          </div>
          <h4>Group grants</h4>
          <div v-for="grant in domainGrants.groups" :key="grant.id" class="grant-row">
            <span>Domain {{ grant.grant_domain }}</span>
            <button class="link-button" :disabled="grantsBusy" @click="emit('delete-grant', { type: 'group', grantId: grant.id })">Remove</button>
          </div>
          <p v-if="!domainGrants.users.length && !domainGrants.groups.length" class="muted">No direct grants configured.</p>
        </section>
      </template>
    </section>
  </div>
</template>
