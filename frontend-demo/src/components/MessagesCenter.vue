<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import { computed } from 'vue';
import type { ApiMessage, ApiNotification, ApiUser } from '../api';

const props = defineProps<{
  messages: ApiMessage[];
  notifications: ApiNotification[];
  unreadCount: number;
  loading: boolean;
  view: 'messages' | 'notifications';
  user: ApiUser | null;
  canWrite: boolean;
  sending: boolean;
  recipient: string;
  content: string;
}>();

const emit = defineEmits<{
  'update:view': [value: 'messages' | 'notifications'];
  'update:recipient': [value: string];
  'update:content': [value: string];
  send: [];
  'mark-message-read': [message: ApiMessage];
  'delete-message': [message: ApiMessage];
  'mark-notification-read': [notification: ApiNotification];
}>();

const recipientModel = computed({
  get: () => props.recipient,
  set: (value: string) => emit('update:recipient', value),
});
const contentModel = computed({
  get: () => props.content,
  set: (value: string) => emit('update:content', value),
});
</script>

<template>
  <div class="page-head">
    <div>
      <p class="eyebrow">COMMUNICATION / INBOX</p>
      <h1>Messages & notifications</h1>
      <p class="muted">Read messages and notifications addressed to your account.</p>
    </div>
    <span class="status review">{{ unreadCount }} unread</span>
  </div>

  <section class="panel">
    <div class="panel-head">
      <div><h2>Inbox</h2><p>Messages and system notifications returned by the CMS API.</p></div>
      <div class="domain-mode">
        <button class="secondary" :class="{ active: view === 'messages' }" @click="emit('update:view', 'messages')">Messages</button>
        <button class="secondary" :class="{ active: view === 'notifications' }" @click="emit('update:view', 'notifications')">Notifications</button>
      </div>
    </div>
    <p v-if="loading" class="muted">Loading communication…</p>
    <template v-else-if="view === 'messages'">
      <p v-if="!messages.length" class="empty">No messages found.</p>
      <div v-for="message in messages" :key="message.msgid" class="grant-row">
        <div>
          <b>{{ message.msg_content || 'Message' }}</b>
          <small>From #{{ message.from_userid }} · To #{{ message.to_userid }} · {{ message.dtime || '' }}</small>
          <span class="status" :class="message.msg_handled ? 'published' : 'pending'">{{ message.msg_handled ? 'Read' : 'Unread' }}</span>
        </div>
        <div>
          <button v-if="canWrite && message.to_userid === user?.id && !message.msg_handled" class="link-button" @click="emit('mark-message-read', message)">Mark read</button>
          <button v-if="canWrite && (message.from_userid === user?.id || user?.role === 'admin')" class="link-button danger" @click="emit('delete-message', message)">Delete</button>
        </div>
      </div>
    </template>
    <template v-else>
      <p v-if="!notifications.length" class="empty">No unread notifications.</p>
      <div v-for="notification in notifications" :key="notification.msgid" class="grant-row">
        <div><b>{{ notification.msg_content || 'Notification' }}</b><small>{{ notification.dtime || '' }}</small></div>
        <button v-if="canWrite" class="link-button" @click="emit('mark-notification-read', notification)">Mark read</button>
      </div>
    </template>
  </section>

  <section v-if="canWrite" class="panel">
    <div class="panel-head"><div><h2>Compose message</h2><p>Send a private message to another registered user.</p></div></div>
    <label>Recipient user ID<input v-model="recipientModel" inputmode="numeric" placeholder="Numeric user ID" /></label>
    <label>Message<textarea v-model="contentModel" rows="4" maxlength="60000" placeholder="Write your message…"></textarea></label>
    <button class="primary" :disabled="sending" @click="emit('send')">{{ sending ? 'Sending…' : 'Send message' }}</button>
  </section>
</template>
