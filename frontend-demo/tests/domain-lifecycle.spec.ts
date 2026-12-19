/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: MIT
 */
import { expect, test, type Page } from '@playwright/test';

type MockOptions = { domainOwnerId?: number; trashed?: string[]; trashedOwnerId?: number; writeDirectory?: boolean; scopes?: string[]; expiredToken?: boolean; nestedDomains?: boolean; admin?: boolean };

async function mockCmsApi(page: Page, options: MockOptions = {}) {
  const calls: Array<{ method: string; path: string; authorization: string | undefined; body?: unknown }> = [];
  const users = [{ id: 1, name: 'Domain Owner', alias_name: 'Owner', email: 'owner@example.test', role: options.admin ? 'admin' : 'user' }];
  const files = [{ id: 1, download_name: 'manual.pdf', extension: 'pdf' }];
  const comments = [
    { id: 41, postid: 12, post_title: 'Commented post', comment_content: 'A pending comment', comment_date: '2026-12-18T09:00:00Z', comment_parent: 0, comment_approved: 0 },
    { id: 42, postid: 13, post_title: 'Another post', comment_content: 'A second comment', comment_date: '2026-12-18T09:30:00Z', comment_parent: 0, comment_approved: 0 },
  ];
  const bookings = [
    { id: 30, post_id: 12, post_title: 'Provider request', provider_id: 1, requester_id: 2, status: 'pending', created_at: '2026-12-18T10:00:00Z', updated_at: '2026-12-18T10:00:00Z' },
    { id: 31, post_id: 13, post_title: 'Requester request', provider_id: 2, requester_id: 1, status: 'pending', created_at: '2026-12-18T11:00:00Z', updated_at: '2026-12-18T11:00:00Z' },
  ];
  const mailSettings: Record<string, unknown> = {
    host: 'smtp.example.test', port: 587, encryption: 'tls', username: 'mailer',
    from_address: 'noreply@example.test', from_name: 'YVSOU CMS', has_password: true,
  };
  const pageSettings: Record<string, unknown> = {
    locale: 'en',
    pages: { about: 'About', contact: 'Contact', terms: 'Terms', privacy: 'Privacy' },
  };
  await page.route('**/api/v1/**', async route => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname.replace('/api/v1', '');
    const method = request.method();
    calls.push({
      method,
      path,
      authorization: request.headers()['authorization'],
      body: (request.method() === 'POST' && path === '/domains') || ((method === 'PUT' && path === '/admin/settings/mail') || (method === 'PUT' && path === '/admin/settings/pages')) ? request.postDataJSON() : undefined,
    });

    const respond = (data: unknown, status = 200, message = 'OK') =>
      route.fulfill({
        status,
        contentType: 'application/json',
        body: JSON.stringify({ success: status < 400, message, data: status < 400 ? data : null, error: status < 400 ? null : { message }, meta: null }),
      });

    if (options.expiredToken && method === 'GET' && ['/posts', '/domains', '/search'].includes(path) && request.headers()['authorization']) {
      return respond(null, 401, 'Token expired');
    }
    if (path === '/auth/login' && method === 'POST') {
      return respond({
        token_type: 'Bearer',
        access_token: 'primary-test-token',
        user: { id: 1, name: 'Domain Owner', email: 'owner@example.test', role: options.admin ? 'admin' : 'user' },
      });
    }
    if (path === '/posts' && method === 'GET') return respond([{ id: 11, post_title: 'Public welcome', post_content: 'Publicly readable article', post_date: '2026-12-16', updated_at: '2026-12-16', post_status: 0, domain_id: '101' }]);
    if (path === '/search' && method === 'GET') return respond({ data: [{ id: 11, post_title: 'Public welcome', post_content: 'Publicly readable article', post_date: '2026-12-16', updated_at: '2026-12-16', post_status: 0, domain_id: '101' }] });
    if (path === '/domains' && method === 'GET') {
      return respond([{ domainid: '101', userid: options.domainOwnerId ?? 1, title: 'Root domain', title_lang: 30, original_title: 'Root domain', original_lang: 30, dictionary_id: 101 }, ...(options.nestedDomains ? [{ domainid: '101.102', userid: options.domainOwnerId ?? 1, title: 'Child domain', title_lang: 30, original_title: 'Child domain', original_lang: 30, dictionary_id: 102 }] : [])]);
    }
    if (path === '/domains' && method === 'POST') {
      const payload = request.postDataJSON() as { parent_domainid: string; title: string; lang: number };
      return respond({ domainid: payload.parent_domainid + '.103', userid: 1, title: payload.title, original_title: payload.title, original_lang: payload.lang, dictionary_id: 103 }, 201, 'Domain created');
    }
    if (path === '/auth/me' && method === 'GET') {
      return respond({ id: 1, name: 'Domain Owner', email: 'owner@example.test', role: options.admin ? 'admin' : 'user' });
    }
    if (path === '/auth/permissions' && method === 'GET') {
      const domainId = url.searchParams.get('domain_id');
      const isOwner = options.domainOwnerId !== undefined ? options.domainOwnerId === 1 : true;
      return respond({
        user: { id: 1, role: options.admin ? 'admin' : 'user', is_admin: !!options.admin },
        api_scopes: options.scopes ?? ['domains.read', 'domains.write', 'domains.members', 'domains.permissions', 'posts.read', 'posts.write', 'bookings.read', 'bookings.write', 'settings.manage', 'tokens.manage'],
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
    if (/^\/domains\/(?!101(?:\/|$))[0-9.]+\/membership$/.test(path) && method === 'GET') {
      const domainId = path.split('/')[2];
      return respond({ domain_id: domainId, status: -1, state: 'not_a_member' });
    }
    if (/^\/domains\/(?!101(?:\/|$))[0-9.]+\/members$/.test(path) && method === 'GET') return respond({ data: [] });
    if (/^\/domains\/(?!101(?:\/|$))[0-9.]+\/membership-requests$/.test(path) && method === 'GET') return respond({ data: [] });
    if (/^\/domains\/(?!101(?:\/|$))[0-9.]+\/grants$/.test(path) && method === 'GET') return respond({ users: [], groups: [] });
    if (path === '/domains/101/membership' && method === 'GET') return respond({ domain_id: '101', status: -1, state: 'not_a_member' });
    if (path === '/domains/101/membership' && method === 'POST') return respond({ domain_id: '101', status: 0, state: 'member' });
    if (path === '/domains/101/membership' && method === 'DELETE') return respond({ domain_id: '101' });
    if (path === '/domains/101/members' && method === 'GET') return respond({ data: [{ id: 2, name: 'Member Two', alias_name: 'Member Two' }] });
    if (path === '/domains/101/membership-requests' && method === 'GET') return respond({ data: [{ id: 3, name: 'Pending User', alias_name: 'Pending User' }] });
    if (path === '/domains/101/membership-requests/3/approve' && method === 'PATCH') return respond({ domain_id: '101', user_id: 3 });
    if (path === '/domains/101/members/2' && method === 'DELETE') return respond({ domain_id: '101', user_id: 2 });
    if (path === '/domains/101/grants' && method === 'GET') return respond({ users: [{ id: 11, domainid: '101', userid: 4 }], groups: [{ id: 12, domainid: '101', grant_domain: '202' }] });
    if (path === '/domains/101/grants' && method === 'POST') return respond({ domain_id: '101' });
    if (path === '/domains/101/grants/user/11' && method === 'DELETE') return respond({ id: 11 });
    if (path === '/domains/101/grants/group/12' && method === 'DELETE') return respond({ id: 12 });
    if (path === '/users' && method === 'GET') return respond({ data: users });
    if (path === '/users' && method === 'POST') {
      const payload = request.postDataJSON() as { name: string; alias_name?: string; email: string };
      const user = { id: 2, ...payload, role: 'user' };
      users.push(user);
      return respond(user, 201, 'User created');
    }
    if (path === '/users/2' && method === 'PATCH') {
      const payload = request.postDataJSON() as { name?: string; alias_name?: string; email?: string; role?: string };
      const user = users.find(item => item.id === 2)!;
      Object.assign(user, payload);
      return respond(user, 200, 'User updated');
    }
    if (path === '/users/2' && method === 'DELETE') {
      const index = users.findIndex(item => item.id === 2);
      if (index >= 0) users.splice(index, 1);
      return respond({ id: 2 }, 200, 'User deleted');
    }
    if (path === '/files' && method === 'GET') return respond({ data: files });
    if (path === '/files' && method === 'POST') {
      const file = { id: 2, download_name: 'uploaded.txt', extension: 'txt' };
      files.push(file);
      return respond(file, 201, 'File uploaded');
    }
    if (path === '/files/1' && method === 'GET') {
      return route.fulfill({ status: 200, contentType: 'application/octet-stream', body: 'test file content' });
    }
    if (path.startsWith('/files/') && method === 'DELETE') {
      const id = Number(path.split('/').pop());
      const index = files.findIndex(file => file.id === id);
      if (index >= 0) files.splice(index, 1);
      return respond({ id }, 200, 'File deleted');
    }
    if (path === '/admin/settings/pages' && method === 'GET') return respond(pageSettings);
    if (path === '/admin/settings/pages' && method === 'PUT') {
      pageSettings.pages = request.postDataJSON();
      return respond(pageSettings, 200, 'Custom page settings updated');
    }
    if (path === '/admin/settings/mail' && method === 'GET') return respond(mailSettings);
    if (path === '/admin/settings/mail' && method === 'PUT') {
      const payload = request.postDataJSON() as Record<string, unknown>;
      Object.assign(mailSettings, payload);
      if (payload.password) mailSettings.has_password = true;
      delete mailSettings.password;
      return respond(mailSettings, 200, 'Mail settings updated');
    }
    if (path === '/admin/api-usage' && method === 'GET') return respond({ data: [], next_page_url: null });
    if (path === '/tokens' && method === 'GET') return respond([{ id: 9, name: 'Vue frontend demo', is_revoked: false, scopes: ['posts.write'] }]);
    if (path === '/tokens/9' && method === 'DELETE') return respond(null);
    if (path === '/comments/moderation' && method === 'GET') return respond({ data: comments.filter(item => item.comment_approved === 0 || item.comment_approved === 2) });
    if (/^\/comments\/[0-9]+\/(approve|reject)$/.test(path) && method === 'PATCH') {
      const parts = path.split('/');
      const comment = comments.find(item => item.id === Number(parts[2]));
      if (!comment) return respond(null, 404, 'Comment not found');
      comment.comment_approved = parts[3] === 'approve' ? 1 : 2;
      return respond(comment, 200, 'Comment moderated');
    }
    if (/^\/comments\/[0-9]+$/.test(path) && method === 'DELETE') {
      const id = Number(path.split('/').pop());
      const index = comments.findIndex(item => item.id === id);
      if (index >= 0) comments.splice(index, 1);
      return respond({ id }, 200, 'Comment deleted');
    }
    if (path === '/bookings' && method === 'GET') return respond({ data: bookings });
    if (path.startsWith('/bookings/') && method === 'PATCH') {
      const id = Number(path.split('/')[2]);
      const booking = bookings.find(item => item.id === id);
      if (!booking) return respond(null, 404, 'Booking not found');
      booking.status = path.endsWith('/cancel') ? 'cancelled' : 'rejected';
      return respond(booking, 200, 'Booking updated');
    }
    if (path === '/domains/trash' && method === 'GET') {
      return respond((options.trashed ?? ['202']).map(domainid => ({ domainid, userid: options.trashedOwnerId ?? 1 })));
    }
    if (path === '/domains/202/restore' && method === 'POST') return respond({ id: '202' });
    if (path === '/domains/202/permanent' && method === 'DELETE') return respond({ id: '202' });
    return respond(null, 404, 'Mock endpoint not found: ' + method + ' ' + path);
  });
  return calls;
}

async function signIn(page: Page) {
  await page.goto('/');
  await page.locator('button.api-connect').click();
  await page.getByLabel('Email').fill('owner@example.test');
  await page.getByLabel('Password').fill('test-password');
  await page.locator('.modal-actions button.primary').click();
  await expect(page.getByText('Connected as Domain Owner.')).toBeVisible();
  await page.locator('.nav-item').filter({ hasText: 'Domains' }).click();
  await expect(page.getByRole('heading', { name: 'Domain management' })).toBeVisible();
}

test('anonymous visitor can browse public domains and published posts without a bearer token', async ({ page }) => {
  const calls = await mockCmsApi(page);
  await page.goto('/');
  await expect(page.getByRole('heading', { name: 'Welcome to YVSOU-CMS' })).toBeVisible();
  await expect(page.getByText('Public welcome')).toBeVisible();
  await expect(page.getByText('Public visitor · read-only')).toBeVisible();
  await page.locator('.nav-item').filter({ hasText: 'Domains' }).click();
  await page.getByPlaceholder('Search domain title or numeric ID...').fill('Root domain');
  await expect(page.getByRole('button', { name: /Root domain/ })).toBeVisible();
  await page.getByRole('button', { name: /Root domain/ }).click();
  await expect(page.getByRole('heading', { name: 'Root domain' })).toBeVisible();
  await expect(page.locator('.profile').getByText('Public visitor')).toBeVisible();
  await expect(page.locator('.profile').getByText('Read-only access')).toBeVisible();
  await expect(page.locator('.sidebar .nav-item').filter({ hasText: 'Bookings' })).toHaveCount(0);
  await expect(page.locator('.sidebar .nav-item').filter({ hasText: 'Users & rights' })).toHaveCount(0);
  await expect(page.locator('.sidebar .nav-item').filter({ hasText: 'Settings' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: '＋ Create content' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: '＋ New domain' })).toHaveCount(0);
  expect(calls.filter(call => call.method === 'GET' && ['/posts', '/domains'].includes(call.path)).every(call => call.authorization === undefined)).toBeTruthy();
  await page.locator('.nav-item').filter({ hasText: 'Content' }).click();
  await page.getByPlaceholder('Search content...').fill('welcome');
  await page.getByRole('button', { name: 'Search', exact: true }).click();
  await expect(page.getByText('1 public result(s) found.')).toBeVisible();
  expect(calls.some(call => call.method === 'GET' && call.path === '/search' && call.authorization === undefined)).toBeTruthy();
});

test('expired stored token falls back to anonymous public browsing', async ({ page }) => {
  const calls = await mockCmsApi(page, { expiredToken: true });
  await page.addInitScript(() => sessionStorage.setItem('yvsou-cms-api-token', 'expired-token'));
  await page.goto('/');
  await expect(page.getByRole('heading', { name: 'Welcome to YVSOU-CMS' })).toBeVisible();
  await expect(page.getByText('Public welcome')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Sign in' })).toBeVisible();
  expect(calls.some(call => call.path === '/posts' && call.authorization === 'Bearer expired-token')).toBeTruthy();
  expect(calls.some(call => call.path === '/posts' && call.authorization === undefined)).toBeTruthy();
  expect(calls.some(call => call.path === '/domains' && call.authorization === undefined)).toBeTruthy();
});

test('authentication dialog traps keyboard focus and closes with Escape', async ({ page }) => {
  await mockCmsApi(page);
  await page.goto('/');
  await page.getByRole('button', { name: 'Sign in' }).click();

  const dialog = page.getByRole('dialog', { name: 'Connect your workspace' });
  await expect(dialog).toBeVisible();
  const closeButton = dialog.locator('.close');
  const cancelButton = dialog.locator('.modal-actions button.secondary');

  await expect(closeButton).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(cancelButton).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(closeButton).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(dialog).toHaveCount(0);
});

test('administrator can update SMTP settings from the Vue administration frontend', async ({ page }) => {
  const calls = await mockCmsApi(page, { admin: true });
  await page.goto('/');
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.getByLabel('Email').fill('owner@example.test');
  await page.getByLabel('Password').fill('test-password');
  await page.locator('.modal-actions button.primary').click();
  await expect(page.getByText('Connected as Domain Owner.')).toBeVisible();

  await page.locator('.nav-item').filter({ hasText: 'Settings' }).click();
  await expect(page.getByRole('heading', { name: 'Settings', exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Mail delivery (SMTP)' })).toBeVisible();
  await page.getByLabel('SMTP host').fill('smtp.updated.example.test');
  await page.getByLabel('Password').fill('new-smtp-secret');
  await page.getByRole('button', { name: 'Save mail settings' }).click();
  await expect(page.getByText('Mail settings saved.')).toBeVisible();

  const update = calls.find(call => call.method === 'PUT' && call.path === '/admin/settings/mail');
  expect(update?.body).toMatchObject({ host: 'smtp.updated.example.test', password: 'new-smtp-secret' });

  await page.getByLabel('About').fill('Updated About page content');
  await page.getByRole('button', { name: 'Save page content' }).click();
  await expect(page.getByText('Localized page content saved.')).toBeVisible();
  const pageUpdate = calls.find(call => call.method === 'PUT' && call.path === '/admin/settings/pages');
  expect(pageUpdate?.body).toMatchObject({ about: 'Updated About page content' });
});

test('direct links to private Vue modules require an authenticated session', async ({ page }) => {
  const calls = await mockCmsApi(page);
  await page.goto('/#/bookings');

  await expect(page.getByRole('heading', { name: 'Welcome to YVSOU-CMS' })).toBeVisible();
  expect(calls.some(call => call.path === '/bookings')).toBeFalsy();
});

test('direct Vue routes enforce backend API scopes before rendering private modules', async ({ page }) => {
  const calls = await mockCmsApi(page, { scopes: ['posts.read'] });
  await page.addInitScript(() => sessionStorage.setItem('yvsou-cms-api-token', 'read-only-token'));
  await page.goto('/#/bookings');

  await expect(page.getByRole('heading', { name: 'Workspace overview' })).toBeVisible();
  expect(calls.some(call => call.path === '/auth/permissions')).toBeTruthy();
  expect(calls.some(call => call.path === '/bookings')).toBeFalsy();
});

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
  expect(calls.some(call => call.method === 'DELETE' && call.path.startsWith('/tokens/'))).toBeFalsy();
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
  expect(calls.some(call => call.method === 'DELETE' && call.path.startsWith('/tokens/'))).toBeFalsy();
});

test('a non-owner does not see domain trash controls for an active domain', async ({ page }) => {
  await mockCmsApi(page, { domainOwnerId: 2, trashed: [] });
  await signIn(page);

  await expect(page.getByRole('button', { name: 'Move domain to trash' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: /Add subdirectory/ })).toHaveCount(0);
  await expect(page.getByRole('button', { name: /Post in this domain/ })).toBeVisible();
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

test('administrator without the core add-child capability cannot create a child domain', async ({ page }) => {
  await mockCmsApi(page, { admin: true, domainOwnerId: 2, trashed: [], writeDirectory: false });
  await signIn(page);

  await expect(page.getByRole('button', { name: /Add subdirectory/ })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Move domain to trash' })).toHaveCount(0);
});

test('administrator cannot mutate another creator’s trashed domain without a core capability', async ({ page }) => {
  await mockCmsApi(page, { admin: true, domainOwnerId: 2, trashedOwnerId: 2 });
  await signIn(page);

  await page.getByRole('button', { name: 'Trash', exact: true }).click();
  await page.getByRole('button', { name: 'Domain 202' }).click();
  await expect(page.getByRole('button', { name: 'Restore domain' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Permanently delete' })).toHaveCount(0);
});

test('administrator navigation still requires the users.read API scope', async ({ page }) => {
  await mockCmsApi(page, { admin: true, scopes: ['domains.read', 'posts.read'] });
  await signIn(page);

  await expect(page.locator('.nav-item').filter({ hasText: 'Users & rights' })).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Domain management' })).toBeVisible();
});

test('domain owner can administer membership and permission grants through core APIs', async ({ page }) => {
  const calls = await mockCmsApi(page);
  await signIn(page);
  await expect(page.getByRole('heading', { name: 'Membership' })).toBeVisible();
  await expect(page.getByText('Pending User')).toBeVisible();
  await page.getByRole('button', { name: 'Approve' }).click();
  await expect(page.getByText('Membership approved.')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Permission grants' })).toBeVisible();
  await page.getByLabel('User ID').fill('5');
  await page.getByRole('button', { name: '＋ Add user grant' }).click();
  await expect(page.getByText('User grant added.')).toBeVisible();
  expect(calls.some(call => call.method === 'PATCH' && call.path === '/domains/101/membership-requests/3/approve')).toBeTruthy();
  expect(calls.some(call => call.method === 'POST' && call.path === '/domains/101/grants')).toBeTruthy();
  expect(calls.filter(call => call.path.startsWith('/domains/101/')).every(call => call.authorization === 'Bearer primary-test-token')).toBeTruthy();
});

test('directory writer cannot administer members or permission grants', async ({ page }) => {
  await mockCmsApi(page, { domainOwnerId: 2, trashed: [], writeDirectory: true });
  await signIn(page);
  await expect(page.getByRole('heading', { name: 'Members', exact: true })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Approve' })).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Permission grants' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Move domain to trash' })).toHaveCount(0);
});

test('domain tree displays localized names and indents visible child domains', async ({ page }) => {
  await mockCmsApi(page, { nestedDomains: true });
  await signIn(page);

  await page.getByRole('button', { name: 'Root tree' }).click();
  const root = page.getByRole('button', { name: /Root domain/ });
  await expect(root).toBeVisible();
  await root.locator('.tree-expander').click();
  const child = page.getByRole('button', { name: /Child domain/ });
  await expect(child).toBeVisible();
  const rootIndent = await root.evaluate(element => Number.parseFloat(getComputedStyle(element.parentElement!).marginLeft) || 0);
  const childIndent = await child.evaluate(element => Number.parseFloat(getComputedStyle(element.parentElement!).marginLeft) || 0);
  expect(childIndent).toBeGreaterThan(rootIndent);

  await child.click();
  await expect(page.locator('.domain-layout .panel').nth(1).getByRole('heading', { name: 'Child domain' })).toBeVisible();
  await expect(page.locator('.domain-layout .panel').nth(1).getByText('101.102')).toBeVisible();
});

test('domain explorer searches titles and creates a child under the selected numeric domain ID', async ({ page }) => {
  const calls = await mockCmsApi(page, { nestedDomains: true });
  await signIn(page);
  await expect(page.getByPlaceholder('Search domain title or numeric ID...')).toBeVisible();
  await page.getByPlaceholder('Search domain title or numeric ID...').fill('Child domain');
  await expect(page.getByRole('button', { name: /Child domain/ })).toBeVisible();
  await page.getByRole('button', { name: /Child domain/ }).click();
  await expect(page.getByRole('heading', { name: 'Child domain' })).toBeVisible();
  await expect(page.getByText('101.102', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: /Add subdirectory/ })).toBeVisible();
  await page.getByRole('button', { name: /Add subdirectory/ }).click();
  await expect(page.getByLabel('Parent domain')).toHaveValue('101.102');
  await page.getByLabel('Original title').fill('Grandchild domain');
  await page.locator('.modal-actions button.primary').click();
  await expect(page.getByText('Subdirectory created.')).toBeVisible();
  const createCall = calls.find(call => call.method === 'POST' && call.path === '/domains');
  expect(createCall?.body).toMatchObject({ parent_domainid: '101.102', title: 'Grandchild domain' });
});

test('administrator can create, edit, and delete users through the user API', async ({ page }) => {
  await mockCmsApi(page, {
    admin: true,
    scopes: ['domains.read', 'domains.write', 'domains.members', 'domains.permissions', 'posts.read', 'posts.write', 'bookings.read', 'bookings.write', 'tokens.manage', 'users.read', 'users.write'],
  });
  await signIn(page);

  await page.locator('.nav-item').filter({ hasText: 'Users & rights' }).click();
  await expect(page.getByRole('heading', { name: 'Users & rights' })).toBeVisible();
  await expect(page.getByText('owner@example.test')).toBeVisible();

  await page.getByRole('button', { name: /Add user/ }).click();
  await page.getByLabel('Name').fill('New Editor');
  await page.getByLabel('Alias').fill('Editor');
  await page.getByLabel('Email').fill('editor@example.test');
  await page.getByLabel('Password').fill('secure-test-password');
  await page.getByRole('button', { name: 'Save user' }).click();
  await expect(page.getByText('User created.')).toBeVisible();
  await expect(page.getByText('editor@example.test')).toBeVisible();

  const editorRow = page.locator('tr').filter({ hasText: 'editor@example.test' });
  await editorRow.getByRole('button', { name: 'Edit' }).click();
  await page.getByLabel('Name').fill('Senior Editor');
  await page.getByLabel('Role').selectOption('admin');
  await page.getByRole('button', { name: 'Save user' }).click();
  await expect(page.getByText('User updated.')).toBeVisible();
  await expect(page.getByText('Senior Editor')).toBeVisible();

  page.once('dialog', dialog => void dialog.accept());
  await page.locator('tr').filter({ hasText: 'editor@example.test' }).getByRole('button', { name: 'Delete' }).click();
  await expect(page.getByText('User deleted.')).toBeVisible();
  await expect(page.getByText('editor@example.test')).toHaveCount(0);
});

test('user can upload, download, and delete private media files through the file API', async ({ page }) => {
  await mockCmsApi(page, {
    scopes: ['domains.read', 'domains.write', 'domains.members', 'domains.permissions', 'posts.read', 'posts.write', 'bookings.read', 'bookings.write', 'files.read', 'files.write', 'tokens.manage'],
  });
  await signIn(page);

  await page.locator('.nav-item').filter({ hasText: 'Media library' }).click();
  await expect(page.getByRole('heading', { name: 'Media library' })).toBeVisible();
  await expect(page.getByText('manual.pdf')).toBeVisible();

  await page.locator('input[type="file"]').setInputFiles({
    name: 'uploaded.txt',
    mimeType: 'text/plain',
    buffer: Buffer.from('CMS media test'),
  });
  await expect(page.getByText('File uploaded.')).toBeVisible();
  await expect(page.getByText('uploaded.txt')).toBeVisible();

  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Download' }).first().click();
  await downloadPromise;

  page.once('dialog', dialog => void dialog.accept());
  await page.locator('tr').filter({ hasText: 'manual.pdf' }).getByRole('button', { name: 'Delete' }).click();
  await expect(page.getByText('File deleted.')).toBeVisible();
  await expect(page.getByText('manual.pdf')).toHaveCount(0);
});

test('workspace pages support direct links and browser back and forward navigation', async ({ page }) => {
  await mockCmsApi(page);
  await page.goto('/#/domains');
  await expect(page.getByRole('heading', { name: 'Domain management' })).toBeVisible();

  await page.locator('.nav-item').filter({ hasText: 'Content' }).click();
  await expect(page.getByRole('heading', { name: 'Content' })).toBeVisible();
  await page.goBack();
  await expect(page.getByRole('heading', { name: 'Domain management' })).toBeVisible();
  await page.goForward();
  await expect(page.getByRole('heading', { name: 'Content' })).toBeVisible();
});

test('booking participants can cancel or reject pending requests with correct status display', async ({ page }) => {
  await mockCmsApi(page, {
    scopes: ['domains.read', 'domains.write', 'domains.members', 'domains.permissions', 'posts.read', 'posts.write', 'bookings.read', 'bookings.write', 'tokens.manage'],
  });
  await signIn(page);
  await page.locator('.nav-item').filter({ hasText: 'Bookings' }).click();
  await expect(page.getByRole('heading', { name: 'Bookings' })).toBeVisible();

  const providerRequest = page.locator('tr').filter({ hasText: 'Provider request' });
  await expect(providerRequest.getByText('Pending')).toBeVisible();
  page.once('dialog', dialog => void dialog.accept());
  await providerRequest.getByRole('button', { name: 'Reject' }).click();
  await expect(page.getByText('Booking request rejected.')).toBeVisible();
  await expect(providerRequest.getByText('Rejected')).toBeVisible();

  const requesterRequest = page.locator('tr').filter({ hasText: 'Requester request' });
  page.once('dialog', dialog => void dialog.accept());
  await requesterRequest.getByRole('button', { name: 'Cancel request' }).click();
  await expect(page.getByText('Booking request cancelled.')).toBeVisible();
  await expect(requesterRequest.getByText('Cancelled')).toBeVisible();
});

test('post owners can moderate pending comments and remove rejected comments', async ({ page }) => {
  await mockCmsApi(page, {
    scopes: ['domains.read', 'domains.write', 'domains.members', 'domains.permissions', 'posts.read', 'posts.write', 'comments.write', 'tokens.manage'],
  });
  await signIn(page);
  await page.locator('.nav-item').filter({ hasText: 'Comments' }).click();
  await expect(page.getByRole('heading', { name: 'Comment moderation' })).toBeVisible();
  await expect(page.getByText('A pending comment')).toBeVisible();

  const first = page.locator('.moderation-item').filter({ hasText: 'A pending comment' });
  await first.getByRole('button', { name: 'Approve' }).click();
  await expect(page.getByText('Comment approved.')).toBeVisible();
  await expect(page.getByText('A pending comment')).toHaveCount(0);

  const second = page.locator('.moderation-item').filter({ hasText: 'A second comment' });
  page.once('dialog', dialog => void dialog.accept());
  await second.getByRole('button', { name: 'Reject' }).click();
  await expect(page.getByText('Comment rejected.')).toBeVisible();
  await expect(second.getByText('Rejected')).toBeVisible();

  page.once('dialog', dialog => void dialog.accept());
  await second.getByRole('button', { name: 'Delete' }).click();
  await expect(page.getByText('Comment deleted.')).toBeVisible();
  await expect(page.getByText('A second comment')).toHaveCount(0);
});
