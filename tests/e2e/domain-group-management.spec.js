/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('domain owner changes group visibility through the browser', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#email').fill('e2e-owner@example.test');
  await page.locator('#password').fill('SecureE2EBrowserPass!2026');
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);

  const groupId = 'root.987654321';
  await page.goto('/domainview/' + groupId);

  const makePrivate = page.locator('form[action$="/group/setprivate"] button[type="submit"]');
  await expect(makePrivate).toBeVisible();
  await makePrivate.click();

  await expect(page.locator('body')).toContainText('You have setprivate.');
  const makePublic = page.locator('form[action$="/group/setpublic"] button[type="submit"]');
  await expect(makePublic).toBeVisible();
  await makePublic.click();

  await expect(page.locator('body')).toContainText('You have setpublic.');
  await expect(page.locator('form[action$="/group/setprivate"] button[type="submit"]')).toBeVisible();
});
