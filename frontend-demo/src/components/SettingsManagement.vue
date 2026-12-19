<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import { reactive, watch } from 'vue';
import type { ApiCustomPageSettings, ApiCustomPageSettingsUpdate, ApiMailSettings, ApiMailSettingsUpdate, ApiPermissions, ApiTokenRecord, ApiUsageRecord } from '../api';

const props = defineProps<{
  permissions: ApiPermissions | null;
  tokens: ApiTokenRecord[];
  tokensLoading: boolean;
  usage: ApiUsageRecord[];
  usageLoading: boolean;
  canManageTokens: boolean;
  isAdmin: boolean;
  previewMode: boolean;
  mailSettings: ApiMailSettings | null;
  mailSettingsLoading: boolean;
  mailSettingsSaving: boolean;
  canManageSettings: boolean;
  pageSettings: ApiCustomPageSettings | null;
  pageSettingsLoading: boolean;
  pageSettingsSaving: boolean;
}>();

const mailForm = reactive({ host: '', port: '', encryption: '', username: '', password: '', from_address: '', from_name: '' });
const pageForm = reactive({ about: '', contact: '', terms: '', privacy: '' });
watch(() => props.pageSettings, settings => {
  pageForm.about = settings?.pages.about ?? '';
  pageForm.contact = settings?.pages.contact ?? '';
  pageForm.terms = settings?.pages.terms ?? '';
  pageForm.privacy = settings?.pages.privacy ?? '';
}, { immediate: true });

watch(() => props.mailSettings, settings => {
  mailForm.host = settings?.host ?? '';
  mailForm.port = settings?.port == null ? '' : String(settings.port);
  mailForm.encryption = settings?.encryption ?? '';
  mailForm.username = settings?.username ?? '';
  mailForm.password = '';
  mailForm.from_address = settings?.from_address ?? '';
  mailForm.from_name = settings?.from_name ?? '';
}, { immediate: true });

function submitPageSettings() {
  const payload: ApiCustomPageSettingsUpdate = { ...pageForm };
  emit('save-page-settings', payload);
}

function submitMailSettings() {
  const payload: ApiMailSettingsUpdate = {
    host: mailForm.host || null,
    port: mailForm.port ? Number(mailForm.port) : null,
    encryption: mailForm.encryption ? mailForm.encryption as 'tls' | 'ssl' : null,
    username: mailForm.username || null,
    from_address: mailForm.from_address || null,
    from_name: mailForm.from_name || null,
  };
  if (mailForm.password) payload.password = mailForm.password;
  emit('save-mail-settings', payload);
}

const emit = defineEmits<{
  'create-token': [];
  'revoke-token': [token: ApiTokenRecord];
  'refresh-usage': [];
  'save-mail-settings': [payload: ApiMailSettingsUpdate];
  'save-page-settings': [payload: ApiCustomPageSettingsUpdate];
}>();
</script>

<template>
  <div class="page-head">
    <div>
      <p class="eyebrow">MANAGEMENT / CONFIGURATION</p>
      <h1>Settings</h1>
      <p class="muted">Workspace configuration and platform preferences.</p>
    </div>
  </div>

  <section v-if="permissions" class="panel">
    <div class="panel-head">
      <div>
        <h2>Current API token scopes</h2>
        <p>These are the endpoint scopes attached to your single login token.</p>
      </div>
    </div>
    <div class="domain-actions">
      <span v-for="scope in permissions.api_scopes" :key="scope" class="status review">{{ scope }}</span>
      <span v-if="!permissions.api_scopes.length" class="muted">No API scopes are assigned to this token.</span>
    </div>
    <p class="muted">Domain permissions are loaded separately when you select a domain. API scopes do not grant access to every domain.</p>
  </section>

  <section v-if="canManageTokens" class="panel">
    <div class="panel-head">
      <div>
        <h2>API tokens</h2>
        <p>Create narrowly scoped tokens for integrations. A newly issued token is shown only once.</p>
      </div>
      <button class="primary" @click="emit('create-token')">＋ Create token</button>
    </div>
    <p v-if="tokensLoading" class="muted">Loading API tokens…</p>
    <p v-else-if="!tokens.length" class="empty">No API tokens found.</p>
    <div v-else class="table-scroll">
      <table>
        <thead><tr><th>NAME</th><th>SCOPES</th><th>EXPIRES</th><th>STATUS</th><th></th></tr></thead>
        <tbody>
          <tr v-for="token in tokens" :key="token.id">
            <td><b>{{ token.name }}</b><small>#{{ token.id }}</small></td>
            <td>{{ token.scopes.join(', ') }}</td>
            <td>{{ token.expires_at || 'No expiry reported' }}</td>
            <td><span class="status" :class="token.is_revoked ? 'draft' : 'published'">{{ token.is_revoked ? 'Revoked' : 'Active' }}</span></td>
            <td><button v-if="!token.is_revoked" class="link-button danger" @click="emit('revoke-token', token)">Revoke</button></td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  <section v-if="isAdmin && canManageTokens" class="panel">
    <div class="panel-head">
      <div>
        <h2>API usage audit</h2>
        <p>Recent API requests recorded by the Laravel audit middleware.</p>
      </div>
      <button class="secondary" :disabled="usageLoading" @click="emit('refresh-usage')">Refresh</button>
    </div>
    <p v-if="usageLoading" class="muted">Loading API usage…</p>
    <p v-else-if="!usage.length" class="empty">No API usage records found.</p>
    <div v-else class="table-scroll">
      <table>
        <thead><tr><th>TIME</th><th>USER</th><th>REQUEST</th><th>STATUS</th><th>DURATION</th><th>IP</th></tr></thead>
        <tbody>
          <tr v-for="entry in usage" :key="entry.id">
            <td>{{ entry.created_at }}</td>
            <td>{{ entry.user_id ?? 'Guest' }}</td>
            <td><b>{{ entry.method }}</b> {{ entry.route }}</td>
            <td><span class="status" :class="entry.status_code >= 400 ? 'draft' : 'published'">{{ entry.status_code }}</span></td>
            <td>{{ entry.duration_ms ?? '—' }} ms</td>
            <td>{{ entry.ip || '—' }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  <section v-if="canManageSettings" class="panel">
    <div class="panel-head">
      <div><h2>Mail delivery (SMTP)</h2><p>These settings are stored by Laravel and shared with the Blade administration frontend.</p></div>
    </div>
    <p v-if="mailSettingsLoading" class="muted">Loading mail settings…</p>
    <form v-else class="settings-form" @submit.prevent="submitMailSettings">
      <label>SMTP host<input v-model="mailForm.host" autocomplete="off" /></label>
      <label>Port<input v-model="mailForm.port" type="number" min="1" max="65535" /></label>
      <label>Encryption<select v-model="mailForm.encryption"><option value="">None</option><option value="tls">TLS</option><option value="ssl">SSL</option></select></label>
      <label>Username<input v-model="mailForm.username" autocomplete="off" /></label>
      <label>Password<input v-model="mailForm.password" type="password" autocomplete="new-password" placeholder="Leave blank to keep the saved password" /></label>
      <label>From address<input v-model="mailForm.from_address" type="email" /></label>
      <label>From name<input v-model="mailForm.from_name" /></label>
      <p class="muted">{{ mailSettings?.has_password ? 'A password is saved. It is never returned by the API.' : 'No SMTP password is currently saved.' }}</p>
      <div><button class="primary" type="submit" :disabled="mailSettingsSaving">{{ mailSettingsSaving ? 'Saving…' : 'Save mail settings' }}</button></div>
    </form>
  </section>

  <section v-if="canManageSettings" class="panel">
    <div class="panel-head">
      <div><h2>Custom public pages</h2><p>About, Contact, Terms and Privacy content for the current site language.</p></div>
      <span v-if="pageSettings" class="status review">{{ pageSettings.locale }}</span>
    </div>
    <p v-if="pageSettingsLoading" class="muted">Loading localized page content…</p>
    <form v-else class="settings-form settings-form-single" @submit.prevent="submitPageSettings">
      <label>About<textarea v-model="pageForm.about" rows="4" maxlength="50000"></textarea></label>
      <label>Contact<textarea v-model="pageForm.contact" rows="4" maxlength="50000"></textarea></label>
      <label>Terms<textarea v-model="pageForm.terms" rows="4" maxlength="50000"></textarea></label>
      <label>Privacy<textarea v-model="pageForm.privacy" rows="4" maxlength="50000"></textarea></label>
      <div><button class="primary" type="submit" :disabled="pageSettingsSaving">{{ pageSettingsSaving ? 'Saving…' : 'Save page content' }}</button></div>
    </form>
  </section>

  <section class="panel">
    <div class="panel-head">
      <div>
        <h2>Platform settings</h2>
        <p>System-wide settings are not yet exposed through the versioned headless API.</p>
      </div>
    </div>
    <p class="muted">These fields remain read-only until the same settings services are available to both Blade and Vue.</p>
  </section>

  <section class="panel settings">
    <div>
      <span><b>Workspace name</b><small>Displayed in the administration sidebar.</small></span>
      <input value="Hangzhou Workspace" disabled />
    </div>
    <div>
      <span><b>Default language</b><small>Initial browser interface language.</small></span>
      <select disabled><option>English</option><option>简体中文</option></select>
    </div>
    <div>
      <span><b>Public registration</b><small>Allow visitors to request an account.</small></span>
      <input type="checkbox" checked disabled />
    </div>
    <div>
      <span><b>Local fixtures</b><small>Development-only sample records; never persisted.</small></span>
      <span class="status" :class="previewMode ? 'pending' : 'published'">{{ previewMode ? 'Enabled' : 'Disabled' }}</span>
    </div>
  </section>
</template>
