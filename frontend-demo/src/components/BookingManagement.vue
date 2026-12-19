<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import { computed } from 'vue';
import type { ApiUser } from '../api';

export type BookingViewItem = {
  id: string;
  customer: string;
  service: string;
  date: string;
  status: string;
  providerId?: number;
  requesterId?: number;
  rawStatus?: string;
};

const props = defineProps<{
  bookings: BookingViewItem[];
  visibleBookings: BookingViewItem[];
  search: string;
  loading: boolean;
  apiConfigured: boolean;
  previewMode: boolean;
  user: ApiUser | null;
  canWrite: boolean;
}>();

const emit = defineEmits<{
  'update:search': [value: string];
  download: [bookingId: string];
  upload: [event: Event, bookingId: string];
  cancel: [bookingId: string];
  reject: [bookingId: string];
  'preview-toggle': [bookingId: string];
}>();

const searchModel = computed({
  get: () => props.search,
  set: (value: string) => emit('update:search', value),
});
const pendingCount = computed(() => props.bookings.filter(item => item.rawStatus === 'pending').length);
const relayedCount = computed(() => props.bookings.filter(item => item.rawStatus === 'relay').length);
</script>

<template>
  <div class="page-head">
    <div><p class="eyebrow">MANAGEMENT / OPERATIONS</p><h1>Bookings</h1><p class="muted">Review requests and manage booking status.</p></div>
    <button class="secondary" disabled title="Booking export is not implemented yet">↓ Export unavailable</button>
  </div>

  <div class="metrics three">
    <article class="metric"><div>Total requests</div><strong>{{ bookings.length }}</strong><small>All accessible booking requests</small></article>
    <article class="metric"><div>Pending review</div><strong>{{ pendingCount }}</strong><small>Awaiting provider action</small></article>
    <article class="metric"><div>Files relayed</div><strong>{{ relayedCount }}</strong><small>Ready for participant download</small></article>
  </div>

  <section class="panel">
    <div class="toolbar">
      <label class="search">⌕ <input v-model="searchModel" placeholder="Search bookings..." /></label>
      <button class="secondary" disabled title="Booking date filters are not implemented yet">▦ Date range unavailable</button>
    </div>
    <p v-if="loading" class="muted">Loading bookings…</p>
    <div v-else class="table-scroll">
      <table>
        <thead><tr><th>BOOKING ID</th><th>CUSTOMER</th><th>SERVICE</th><th>DATE</th><th>STATUS</th><th>ACTION</th></tr></thead>
        <tbody>
          <tr v-for="item in visibleBookings" :key="item.id">
            <td><b>{{ item.id }}</b></td>
            <td>{{ item.customer }}</td>
            <td>{{ item.service }}</td>
            <td>{{ item.date }}</td>
            <td><span class="status" :class="item.status.toLowerCase()">{{ item.status }}</span></td>
            <td>
              <template v-if="apiConfigured && user">
                <button v-if="item.rawStatus === 'relay'" class="link-button" @click="emit('download', item.id)">Download file</button>
                <template v-else-if="canWrite && item.rawStatus === 'pending' && item.providerId === user.id">
                  <label class="link-button upload-action">Upload file<input type="file" accept=".pdf,.doc,.docx,.txt,.rtf,.png,.jpg,.jpeg" @change="emit('upload', $event, item.id)" /></label>
                  <button class="link-button danger" @click="emit('reject', item.id)">Reject</button>
                </template>
                <button v-else-if="canWrite && item.rawStatus === 'pending' && item.requesterId === user.id" class="link-button danger" @click="emit('cancel', item.id)">Cancel request</button>
                <span v-else>—</span>
              </template>
              <button v-else-if="previewMode" class="link-button" @click="emit('preview-toggle', item.id)">{{ item.status === 'Pending' ? 'Confirm' : 'Reopen' }}</button>
              <span v-else>—</span>
            </td>
          </tr>
          <tr v-if="!visibleBookings.length"><td colspan="6" class="empty">No bookings match your search.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
