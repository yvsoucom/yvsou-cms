/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

const password = 'SecureE2EBrowserPass!2026';

async function login(page, email) {
  await page.goto('/login');
  await page.locator('#email').fill(email);
  await page.locator('#password').fill(password);
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);
}

async function postJson(page, url, body) {
  return page.evaluate(async ({ url, body }) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
      },
      ...(body ? { body } : {}),
    });
    return { status: response.status, data: await response.json().catch(() => null) };
  }, { url, body });
}

test('member requests a file, owner relays it, and only the booking parties can download it', async ({ browser }) => {
  const memberContext = await browser.newContext();
  const memberPage = await memberContext.newPage();
  await login(memberPage, 'e2e-member@example.test');

  const groupId = 'root.987654323';
  await memberPage.goto('/post/postview/' + groupId);
  const postLink = memberPage.getByRole('link', { name: 'E2E booking seeded post' });
  await expect(postLink).toBeVisible();
  const href = await postLink.getAttribute('href');
  const postId = href.match(/\/(\d+)(?:\?.*)?$/)?.[1];
  expect(postId).toBeTruthy();

  const ownRequest = await postJson(memberPage, '/book/posts/' + postId + '/book');
  // The member is not the author, so the request should create a pending booking.
  expect(ownRequest.status).toBe(201);
  expect(ownRequest.data.booking.status).toBe('pending');
  const bookingId = ownRequest.data.booking.id;

  const ownerContext = await browser.newContext();
  const ownerPage = await ownerContext.newPage();
  await login(ownerPage, 'e2e-owner@example.test');

  const authorRequest = await postJson(ownerPage, '/book/posts/' + postId + '/book');
  expect(authorRequest.status).toBe(409);

  const uploadResult = await ownerPage.evaluate(async ({ bookingId }) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const form = new FormData();
    form.append('file', new File(['E2E relayed booking file.'], 'relay.txt', { type: 'text/plain' }));
    const response = await fetch('/book/bookings/' + bookingId + '/upload', {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
      },
      body: form,
    });
    return { status: response.status, data: await response.json().catch(() => null) };
  }, { bookingId });
  expect(uploadResult.status).toBe(200);
  expect(uploadResult.data.booking.status).toBe('relay');

  const download = await memberPage.evaluate(async ({ bookingId }) => {
    const response = await fetch('/book/bookings/' + bookingId + '/download');
    return { status: response.status, content: await response.text() };
  }, { bookingId });
  expect(download.status).toBe(200);
  expect(download.content).toContain('E2E relayed booking file.');

  const outsiderContext = await browser.newContext();
  const outsiderPage = await outsiderContext.newPage();
  await login(outsiderPage, 'e2e-admin@example.test');
  const outsiderDownload = await outsiderPage.evaluate(async ({ bookingId }) => {
    const response = await fetch('/book/bookings/' + bookingId + '/download');
    return response.status;
  }, { bookingId });
  expect(outsiderDownload).toBe(404);

  await memberContext.close();
  await ownerContext.close();
  await outsiderContext.close();
});
