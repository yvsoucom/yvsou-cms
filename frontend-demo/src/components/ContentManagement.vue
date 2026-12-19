<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import type { ApiPost } from '../api';

export type ContentViewItem = {
  id: number;
  title: string;
  content: string;
  domain: string;
  status: string;
  updated: string;
};

defineProps<{
  posts: ContentViewItem[];
  visiblePosts: ContentViewItem[];
  search: string;
  apiConfigured: boolean;
  canWrite: boolean;
  canRequestBooking: boolean;
}>();

const emit = defineEmits<{
  'update:search': [value: string];
  search: [];
  create: [];
  edit: [post: ContentViewItem];
  'request-file': [postId: number];
}>();
</script>

<template>
  <div class="page-head">
    <div><p class="eyebrow">WORKSPACE / PUBLISHING</p><h1>Content</h1><p class="muted">Create, organize and publish pages across your domains.</p></div>
    <button v-if="canWrite" class="primary" @click="emit('create')">＋ Create content</button>
  </div>
  <section class="panel">
    <div class="toolbar">
      <label class="search">⌕ <input :value="search" placeholder="Search content..." @input="emit('update:search', ($event.target as HTMLInputElement).value)" @keyup.enter="emit('search')" /></label>
      <button v-if="apiConfigured" class="secondary" @click="emit('search')">Search</button>
      <button v-else class="secondary" disabled title="Server-side filters require a connected CMS API">☷ Filters unavailable</button>
    </div>
    <div class="table-scroll">
      <table>
        <thead><tr><th>TITLE</th><th>DOMAIN</th><th>STATUS</th><th>LAST UPDATED</th><th></th></tr></thead>
        <tbody>
          <tr v-for="post in visiblePosts" :key="post.id">
            <td><span class="doc">▤</span><b>{{ post.title }}</b></td>
            <td>{{ post.domain }}</td>
            <td><span class="status" :class="post.status.toLowerCase()">{{ post.status }}</span></td>
            <td>{{ post.updated }}</td>
            <td>
              <button v-if="canWrite" class="link-button" @click="emit('edit', post)">Edit</button>
              <button v-if="canRequestBooking" class="link-button" @click="emit('request-file', post.id)">Request file</button>
            </td>
          </tr>
          <tr v-if="!visiblePosts.length"><td colspan="5" class="empty">No content matches your search.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
