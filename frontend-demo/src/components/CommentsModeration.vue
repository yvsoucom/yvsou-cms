<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import type { ApiComment } from '../api';

defineProps<{
  comments: ApiComment[];
  loading: boolean;
}>();

const emit = defineEmits<{
  refresh: [];
  approve: [comment: ApiComment];
  reject: [comment: ApiComment];
  delete: [comment: ApiComment];
}>();
</script>

<template>
  <div class="page-head">
    <div>
      <p class="eyebrow">CONTENT / MODERATION</p>
      <h1>Comment moderation</h1>
      <p class="muted">Review comments on posts you are authorized to manage.</p>
    </div>
    <button class="secondary" :disabled="loading" @click="emit('refresh')">Refresh</button>
  </div>

  <section class="panel">
    <div class="panel-head">
      <div><h2>Moderation queue</h2><p>Pending and rejected comments; public comment reads remain approved-only.</p></div>
      <span class="status review">{{ comments.length }} items</span>
    </div>
    <p v-if="loading" class="muted">Loading moderation queue…</p>
    <p v-else-if="!comments.length" class="empty">No comments require moderation.</p>
    <div v-else class="moderation-list">
      <article v-for="comment in comments" :key="comment.id" class="moderation-item">
        <div class="moderation-meta">
          <b>{{ comment.post_title || ('Post #' + comment.postid) }}</b>
          <span class="status" :class="comment.comment_approved===2?'draft':'pending'">{{ comment.comment_approved===2?'Rejected':'Pending' }}</span>
          <small>{{ comment.comment_date || '' }} · Comment #{{ comment.id }}</small>
        </div>
        <p>{{ comment.comment_content }}</p>
        <div class="actions">
          <button class="primary" @click="emit('approve', comment)">Approve</button>
          <button class="secondary" @click="emit('reject', comment)">Reject</button>
          <button class="link-button danger" @click="emit('delete', comment)">Delete</button>
        </div>
      </article>
    </div>
  </section>
</template>
