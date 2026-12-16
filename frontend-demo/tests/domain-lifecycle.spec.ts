/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: MIT
 */
import { expect, test, type Page } from '@playwright/test';

type MockOptions = { domainOwnerId?: number; trashed?: string[]; writeDirectory?: boolean; scopes?: string[] };

async function mockCmsApi(page: Page, options: MockOptions = {}) {
  const calls: Array<{ method: string; path: string; authorization: string | undefined }> = [];
  await page.route('**/api/v1/**', async route => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname.replace('/api/v1', '');
    const method = request.method();
    calls.push({
      method,
      path,
      authorization: request.headers()['authorization'],
    });

    const respond = (data: unknown, status = 200, message = 'OK') =>
      route.fulfill({
        status,
        contentType: 'application/json',
        body: JSON.stringify({ success: status < 400, message, data: status < 400 ? data : null, error: status < 400 ? null : { message }, meta: null }),
      });

    if (path === '/auth/login' && method === 'POST') {
      return respond({
        token_type: 'Bearer',
        access_token: 'primary-test-token',
        user: { id: 1, name: 'Domain Owner', email: 'owner@example.test', role: 'user' },
      });
    }
    if (path === '/posts' && method === 'GET') return respond([]);
    if (path === '/domains' && method === 'GET') {
      return respond([{ domainid: '101', userid: options.domainOwnerId ?? 1 }]);
    }
    if (path === '/auth/me' && method === 'GET') {
      return respond({ id: 1, name: 'Domain Owner', email: 'owner@example.test', role: 'user' });
    }
    if (path === '/auth/permissions' && method === 'GET') {
      const domainId = url.searchParams.get('domain_id');
      const isOwner = options.domainOwnerId !== undefined ? options.domainOwnerId === 1 : true;
      return respond({
        user: { id: 1, role: 'user', is_admin: false },
        api_scopes: options.scopes ?? ['domains.read', 'domains.write', 'posts.read', 'posts.write', 'bookings.read', 'bookings.write', 'tokens.manage'],
        domain: domainId ? {
          id: domainId,
          is_owner: isOwner,
          is_member: false,
          is_granted_user: false,
          is_granted_group: false,
          can_view: true,
          show_directory: true,
          read_directory: true,
          write_directory: options.writeDirectory ?? true,
          add_child: isOwner,
          manage_domain: isOwner,
          manage_members: isOwner,
          manage_permissions: isOwner,
        } : null,
      });
    }
    if (path === '/tokens' && method === 'GET') return respond([{ id: 9, name: 'Vue frontend demo', is_revoked: false, scopes: ['posts.write'] }]);
    if (path === '/tokens/9' && method === 'DELETE') return respond(null);
    if (path === '/bookings' && method === 'GET') return respond([]);
    if (path === '/domains/trash' && method === 'GET') {
      return respond((options.trashed ?? ['202']).map(domainid => ({ domainid, userid: 1 })));
    }
    if (path === '/domains/202/restore' && method === 'POST') return respond({ id: '202' });
    if (path === '/domains/202/permanent' && method === 'DELETE') return respond({ id: '202' });
    return respond(null, 404, 'Mock endpoint not found: ' + method + ' ' + path);
  });
  return calls;
}

async function signIn(page: Page) {
  await page.goto('/');
  await page.getByRole('button', { name: 'Connect / sign in' }).click();
  await page.getByLabel('Email').fill('owner@example.test');
  await page.getByLabel('Password').fill('test-password');
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page.getByText('Connected as Domain Owner.')).toBeVisible();
  await page.locator('.nav-item').filter({ hasText: 'Domains' }).click();
  await expect(page.getByRole('heading', { name: 'Domain management' })).toBeVisible();
}

test('domain owner can restore a trashed domain without changing its children', async ({ page }) => {
  const calls = await mockCmsApi(page);
  await signIn(page);

  await page.getByRole('button', { name: 'Trash', exact: true }).click();
  await page.getByRole('button', { name: 'Domain 202' }).click();
  await expect(page.getByRole('button', { name: 'Restore domain' })).toBeVisible();

  page.once('dialog', dialog => {
    expect(dialog.message()).toContain('children will remain in their current trash state');
    void dialog.accept();
  });
  await page.getByRole('button', { name: 'Restore domain' }).click();

  await expect(page.getByText('Domain restored. Children were not changed.')).toBeVisible();
  const restoreCall = calls.find(call => call.method === 'POST' && call.path === '/domains/202/restore');
  expect(restoreCall).toBeTruthy();
  expect(restoreCall?.authorization).toBe('Bearer primary-test-token');
  expect(calls.some(call => call.method === 'POST' && call.path === '/tokens')).toBeFalsy();
  expect(calls.find(call => call.method === 'GET' && call.path === '/tokens')?.authorization).toBe('Bearer primary-test-token');
  expect(calls.find(call => call.method === 'DELETE' && call.path === '/tokens/9')?.authorization).toBe('Bearer primary-test-token');
});

test('domain owner can request permanent deletion from trash after confirmation', async ({ page }) => {
  const calls = await mockCmsApi(page);
  await signIn(page);

  await page.getByRole('button', { name: 'Trash', exact: true }).click();
  await page.getByRole('button', { name: 'Domain 202' }).click();
  page.once('dialog', dialog => {
    expect(dialog.message()).toContain('Every descendant must already be trashed');
    void dialog.accept();
  });
  await page.getByRole('button', { name: 'Permanently delete' }).click();

  await expect(page.getByText('Domain subtree permanently deleted.')).toBeVisible();
  const deleteCall = calls.find(call => call.method === 'DELETE' && call.path === '/domains/202/permanent');
  expect(deleteCall).toBeTruthy();
  expect(deleteCall?.authorization).toBe('Bearer primary-test-token');
  expect(calls.some(call => call.method === 'POST' && call.path === '/tokens')).toBeFalsy();
  expect(calls.find(call => call.method === 'GET' && call.path === '/tokens')?.authorization).toBe('Bearer primary-test-token');
  expect(calls.find(call => call.method === 'DELETE' && call.path === '/tokens/9')?.authorization).toBe('Bearer primary-test-token');
});

test('a non-owner does not see domain trash controls for an active domain', async ({ page }) => {
  await mockCmsApi(page, { domainOwnerId: 2, trashed: [] });
  await signIn(page);

  await expect(page.getByRole('button', { name: 'Move domain to trash' })).toHaveCount(0);
  await expect(page.getByText('The core has not granted domain-management permission.')).toBeVisible();
});

test('directory writer sees file-write permission but not domain-management controls', async ({ page }) => {
  await mockCmsApi(page, { domainOwnerId: 2, trashed: [], writeDirectory: true });
  await signIn(page);

  await expect(page.getByRole('button', { name: 'Move domain to trash' })).toHaveCount(0);
  const details = page.locator('.domain-layout .details').nth(1);
  await expect(details.getByText('Write directory')).toBeVisible();
  await expect(details.getByText('Manage domain')).toBeVisible();
  await expect(details.getByText('Allowed', { exact: true })).toHaveCount(2);
  await expect(details.getByText('Not allowed', { exact: true })).toHaveCount(4);
});

test('Vue hides navigation and write controls when the token lacks API scopes', async ({ page }) => {
  await mockCmsApi(page, { scopes: ['domains.read', 'posts.read'] });
  await signIn(page);

  await expect(page.locator('.nav-item').filter({ hasText: 'Domains' })).toBeVisible();
  await expect(page.getByRole('button', { name: '＋ New domain' })).toHaveCount(0);
  await expect(page.locator('.nav-item').filter({ hasText: 'Content' })).toBeVisible();
  await expect(page.locator('.nav-item').filter({ hasText: 'Bookings' })).toBeHidden();

  await page.locator('.nav-item').filter({ hasText: 'Content' }).click();
  await expect(page.getByRole('heading', { name: 'Content' })).toBeVisible();
  await expect(page.getByRole('button', { name: '＋ Create content' })).toHaveCount(0);
});
