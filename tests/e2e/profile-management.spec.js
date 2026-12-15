/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('authenticated user updates profile information through the browser', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#email').fill('e2e-owner@example.test');
  await page.locator('#password').fill('SecureE2EBrowserPass!2026');
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);

  await page.goto('/admin/profile/edit');
  const alias = page.locator('#alias_name');
  await expect(alias).toHaveValue('E2E Owner');
  await alias.fill('E2E Owner Browser Updated');
  await page.locator('form[action$="/admin/profile/update"] button[type="submit"]').click();

  await expect(page.locator('#alias_name')).toHaveValue('E2E Owner Browser Updated');
  await page.reload();
  await expect(page.locator('#alias_name')).toHaveValue('E2E Owner Browser Updated');
});
