<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import type { ApiPermissions, ApiUser } from '../api';

defineProps<{
  users: ApiUser[];
  currentUser: ApiUser | null;
  permissions: ApiPermissions | null;
  selectedDomainPermissions: ApiPermissions['domain'];
  canManageUsers: boolean;
  previewMode: boolean;
}>();

const emit = defineEmits<{
  create: [];
  edit: [user: ApiUser];
  delete: [user: ApiUser];
}>();
</script>

<template>
  <div class="page-head">
    <div>
      <p class="eyebrow">MANAGEMENT / ACCESS CONTROL</p>
      <h1>Users & rights</h1>
      <p class="muted">Manage workspace members and their access boundaries.</p>
    </div>
    <button v-if="canManageUsers" class="primary" @click="emit('create')">＋ Add user</button>
  </div>

  <section v-if="permissions" class="panel">
    <div class="panel-head"><div><h2>Current token scopes</h2><p>Scopes attached to this single login token, returned by the core API.</p></div></div>
    <div class="domain-actions">
      <span v-for="scope in permissions.api_scopes" :key="scope" class="status review">{{ scope }}</span>
      <span v-if="!permissions.api_scopes.length" class="muted">No API scopes are assigned to this token.</span>
    </div>
  </section>

  <section v-if="currentUser && selectedDomainPermissions" class="panel">
    <div class="panel-head"><div><h2>Selected domain permissions</h2><p>Effective permissions returned by the core for {{ selectedDomainPermissions.id }}.</p></div></div>
    <dl class="details">
      <div><dt>Read directory</dt><dd>{{ selectedDomainPermissions.read_directory ? 'Allowed' : 'Not allowed' }}</dd></div>
      <div><dt>Write directory</dt><dd>{{ selectedDomainPermissions.write_directory ? 'Allowed' : 'Not allowed' }}</dd></div>
      <div><dt>Add child domain</dt><dd>{{ selectedDomainPermissions.add_child ? 'Allowed' : 'Not allowed' }}</dd></div>
      <div><dt>Manage domain</dt><dd>{{ selectedDomainPermissions.manage_domain ? 'Allowed' : 'Not allowed' }}</dd></div>
      <div><dt>Manage members / permissions</dt><dd>{{ selectedDomainPermissions.manage_members && selectedDomainPermissions.manage_permissions ? 'Allowed' : 'Not allowed' }}</dd></div>
    </dl>
  </section>

  <section v-if="currentUser && permissions?.api_scopes.includes('users.read')" class="panel">
    <div class="panel-head"><div><h2>Users</h2><p>Live user records returned by the CMS API.</p></div></div>
    <div v-if="!users.length" class="empty">No users were returned.</div>
    <div v-else class="table-scroll">
      <table>
        <thead><tr><th>USER</th><th>EMAIL</th><th>ROLE</th><th>ACTIONS</th></tr></thead>
        <tbody>
          <tr v-for="user in users" :key="user.id">
            <td><b>{{ user.name }}</b><small v-if="user.alias_name">{{ user.alias_name }}</small></td>
            <td>{{ user.email }}</td>
            <td>{{ user.role || 'Member' }}</td>
            <td>
              <button v-if="canManageUsers" class="link-button" @click="emit('edit', user)">Edit</button>
              <button v-if="canManageUsers && user.id !== currentUser?.id" class="link-button danger" @click="emit('delete', user)">Delete</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  <section v-else-if="previewMode" class="panel">
    <div class="panel-head"><div><h2>Permission model preview</h2><p>Illustrative role examples only; not live user records.</p></div></div>
    <div class="roles">
      <article><span class="role-icon violet">♙</span><b>Administrator</b><p>Workspace configuration and user management.</p><small>ADMINISTRATOR</small></article>
      <article><span class="role-icon blue">✎</span><b>Domain creator</b><p>Can update domains they created and manage their content.</p><small>CREATOR RIGHTS</small></article>
      <article><span class="role-icon green">▤</span><b>Directory writer</b><p>Can create and edit files in permitted directories, not edit the domain itself.</p><small>WRITEDIR</small></article>
    </div>
  </section>
</template>
