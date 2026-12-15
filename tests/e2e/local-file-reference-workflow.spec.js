/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('owner creates and edits a local-file reference through the browser', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#email').fill('e2e-owner@example.test');
  await page.locator('#password').fill('SecureE2EBrowserPass!2026');
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);

  const groupId = 'root.987654321';
  const originalReference = 'C:\\Shared\\Research\\draft-v1.pdf';
  const updatedReference = '\\\\NAS\\archive\\final-draft.pdf';

  await page.goto('/post/localcreate/' + groupId);
  await expect(page.locator('#local_file')).toBeVisible();
  await page.locator('#title').fill('Browser local-file reference post');
  await page.locator('#ys_editor').fill('<p>Local file reference created through the browser.</p>');
  await page.locator('#local_file').fill(originalReference);
  await page.locator('form[action$="/post/localstore"] button[type="submit"]').click();

  await expect(page).toHaveURL(new RegExp('/post/index/' + groupId + '/\\d+$'));
  const postId = page.url().split('/').pop();

  await page.goto('/post/localedit/' + groupId + '/' + postId);
  await expect(page.locator('#local_file')).toHaveValue(originalReference);
  await page.locator('#local_file').fill(updatedReference);
  await page.locator('#title').fill('Browser local-file reference post updated');
  await page.locator('form[action$="/post/update"] button[type="submit"]').click();

  await page.goto('/post/localedit/' + groupId + '/' + postId);
  await expect(page.locator('#local_file')).toHaveValue(updatedReference);
  await expect(page.locator('#title')).toHaveValue('Browser local-file reference post updated');

  // An empty field explicitly clears the optional reference.
  await page.locator('#local_file').fill('');
  await page.locator('form[action$="/post/update"] button[type="submit"]').click();
  await page.goto('/post/localedit/' + groupId + '/' + postId);
  await expect(page.locator('#local_file')).toHaveValue('');
});
