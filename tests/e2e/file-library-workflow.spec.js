/* SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd. */
import { expect, test } from '@playwright/test';

test('authenticated owner can open the file library from the post editor', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#email').fill('e2e-owner@example.test');
  await page.locator('#password').fill('SecureE2EBrowserPass!2026');
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);
  await page.goto('/post/create/root.987654321');
  await expect(page.locator('#ys_editor')).toBeVisible();
  await page.locator('.trumbowyg-insertLibraryFile-button').click();
  await expect(page.locator('#fileLibraryModal')).toBeVisible();
});
