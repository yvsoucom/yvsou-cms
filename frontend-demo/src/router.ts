/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: MIT
 */
import { createRouter, createWebHistory } from 'vue-router';

const pages = [
  'overview',
  'domains',
  'media',
  'content',
  'bookings',
  'messages',
  'comments',
  'users',
  'settings',
  'website',
] as const;

export const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    ...pages.map(page => ({
      path: page === 'overview' ? '/' : `/${page}`,
      name: page,
      component: () => import('./App.vue'),
    })),
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
  scrollBehavior: () => ({ top: 0 }),
});
