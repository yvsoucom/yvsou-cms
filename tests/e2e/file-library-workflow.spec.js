/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('authenticated owner uploads a file and inserts it from the file library', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#email').fill('e2e-owner@example.test');
  await page.locator('#password').fill('SecureE2EBrowserPass!2026');
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);

  await page.goto('/post/create/root.987654321');
  await expect(page.locator('#ys_editor')).toBeVisible();

  await page.locator('.trumbowyg-upload-button').click();
  const uploadDialog = page.locator('.trumbowyg-modal-box');
  await expect(uploadDialog).toBeVisible();
  await uploadDialog.locator('input[type="file"]').setInputFiles({
    name: 'e2e-browser-image.png',
    mimeType: 'image/png',
    buffer: Buffer.concat([Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jJr8AAAAASUVORK5CYII=', 'base64'), Buffer.from(String(Date.now()))]),
  });

  const [uploadResponse] = await Promise.all([
    page.waitForResponse(response => response.url().endsWith('/post/upload') && response.request().method() === 'POST'),
    uploadDialog.locator('button[type="submit"]').click(),
  ]);
  expect(uploadResponse.status()).toBe(200);
  expect((await uploadResponse.json()).success).toBe(true);

  const processResponse = await page.waitForResponse(response =>
    response.url().endsWith('/post/processUpload') && response.request().method() === 'POST'
  );
  expect(processResponse.status()).toBe(200);
  expect((await processResponse.json()).filedownloadname).toBe('e2e-browser-image.png');

  await page.locator('.trumbowyg-insertLibraryFile-button').click();
  const libraryModal = page.locator('#fileLibraryModal');
  await expect(libraryModal).toBeVisible();
  const libraryFile = page.locator('#fileLibraryList').getByText('e2e-browser-image.png').first();
  await expect(libraryFile).toBeVisible();
  await libraryFile.click();
  await expect(page.locator('.trumbowyg-editor img[src*="/protected/"]').first()).toBeVisible();

  await page.locator('#title').fill('Browser file-library post');
  await page.locator('form[action$="/post/store"] button[type="submit"]').click();
  await expect(page.locator('body')).toContainText('Browser file-library post');
  const renderedImage = page.locator('.prose img[src*="/protected/"]').first();
  await expect(renderedImage).toBeVisible();
  await expect.poll(() => renderedImage.evaluate(image => image.naturalWidth)).toBeGreaterThan(0);
});
