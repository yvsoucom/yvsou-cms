<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import type { ApiFile } from '../api';

defineProps<{
  files: ApiFile[];
  loading: boolean;
  uploading: boolean;
  canUpload: boolean;
  canDelete: boolean;
}>();

const emit = defineEmits<{
  refresh: [];
  upload: [event: Event];
  download: [file: ApiFile];
  delete: [file: ApiFile];
}>();
</script>

<template>
  <div class="page-head">
    <div>
      <p class="eyebrow">WORKSPACE / ASSETS</p>
      <h1>Media library</h1>
      <p class="muted">Manage files uploaded to your CMS account.</p>
    </div>
    <label v-if="canUpload" class="primary upload-action">
      {{ uploading ? 'Uploading…' : '＋ Upload file' }}
      <input type="file" :disabled="uploading" @change="emit('upload', $event)" />
    </label>
  </div>

  <section class="panel">
    <div class="panel-head">
      <div>
        <h2>Your files</h2>
        <p>Private uploads associated with your account.</p>
      </div>
      <button class="secondary" :disabled="loading" @click="emit('refresh')">Refresh</button>
    </div>
    <p v-if="loading" class="muted">Loading files…</p>
    <p v-else-if="!files.length" class="empty">No files have been uploaded yet.</p>
    <div v-else class="table-scroll">
      <table>
        <thead><tr><th>FILE NAME</th><th>TYPE</th><th>ACTIONS</th></tr></thead>
        <tbody>
          <tr v-for="file in files" :key="file.id">
            <td><b>{{ file.download_name }}</b><small>#{{ file.id }}</small></td>
            <td>{{ file.extension.toUpperCase() }}</td>
            <td>
              <button class="link-button" @click="emit('download', file)">Download</button>
              <button v-if="canDelete" class="link-button danger" @click="emit('delete', file)">Delete</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
