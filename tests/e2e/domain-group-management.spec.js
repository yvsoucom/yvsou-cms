/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('domain owner changes group visibility through the browser', async ({ page, browser }) => {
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

  // A separate member account joins and leaves the now-public group in the browser.
  // Use an isolated browser context so the member starts with a separate session.
  const memberContext = await browser.newContext();
  const memberPage = await memberContext.newPage();
  await memberPage.goto('/login');
  await memberPage.locator('#email').fill('e2e-member@example.test');
  await memberPage.locator('#password').fill('SecureE2EBrowserPass!2026');
  await memberPage.locator('form[method="POST"] button[type="submit"]').click();
  await expect(memberPage).toHaveURL(/dashboard$/);

  await memberPage.goto('/domainview/' + groupId);
  const joinForm = memberPage.locator('form[action$="/group/' + groupId + '/joingroup"]');
  await expect(joinForm).toBeVisible();
  await joinForm.locator('button[type="submit"]').click();
  await expect(memberPage.locator('body')).toContainText('You have joined the group.');

  const quitForm = memberPage.locator('form[action$="/group/' + groupId + '/quitgroup"]');
  await expect(quitForm).toBeVisible();
  await quitForm.locator('button[type="submit"]').click();
  await expect(memberPage.locator('body')).toContainText('You have left the group.');
  await expect(memberPage.locator('form[action$="/group/' + groupId + '/joingroup"]')).toBeVisible();
  await memberContext.close();
});
