/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: MIT
 */
import { createRouter, createWebHashHistory } from 'vue-router';
import { clearApiToken, currentPermissions, getApiToken } from './api';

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
  history: createWebHashHistory(),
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

const authenticatedPages = new Set(['media', 'bookings', 'messages', 'comments', 'users', 'settings']);

router.beforeEach(async to => {
  const page = typeof to.name === 'string' ? to.name : '';
  if (!authenticatedPages.has(page)) return true;
  if (!getApiToken()) return { name: 'overview' };

  try {
    const permissions = await currentPermissions();
    const scopes = new Set(permissions.api_scopes);
    const allowed = (() => {
      switch (page) {
        case 'media':
          return scopes.has('files.read');
        case 'bookings':
          return scopes.has('bookings.read');
        case 'messages':
          return scopes.has('messages.read') || scopes.has('messages.write');
        case 'comments':
          return scopes.has('comments.write');
        case 'users':
          return permissions.user.role === 'admin' && scopes.has('users.read');
        case 'settings':
          return true;
        default:
          return false;
      }
    })();

    return allowed ? true : { name: 'overview' };
  } catch {
    clearApiToken();
    return { name: 'overview' };
  }
});
