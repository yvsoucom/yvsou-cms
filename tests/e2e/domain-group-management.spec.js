/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('domain owner manages visibility and approves a private-group join request in the browser', async ({ page, browser }) => {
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

  // A separate member account exercises both public membership and private approval.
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

  // Switch to private. A new member request must remain pending until the owner approves it.
  await page.locator('form[action$="/group/setprivate"] button[type="submit"]').click();
  await expect(page.locator('body')).toContainText('You have setprivate.');

  await memberPage.goto('/domainview/' + groupId);
  await memberPage.locator('form[action$="/group/' + groupId + '/joingroup"] button[type="submit"]').click();
  await expect(memberPage.locator('body')).toContainText('Your request to join the group has been submitted.');

  // The owner opens the approval queue through the actual group-management menu.
  await page.locator('button').filter({ hasText: '👥' }).click();
  const approvalLink = page.locator('form[action$="/group/approvegroup"] button[type="submit"]');
  await expect(approvalLink).toBeVisible();
  await approvalLink.click();
  await expect(page).toHaveURL(/\/group\/approvegroup\?/);
  await expect(page.locator('body')).toContainText('e2e-member@example.test');

  const pendingMemberRow = page.locator('tr').filter({ hasText: 'e2e-member@example.test' });
  await pendingMemberRow.locator('input[name="selected_users[]"]').check();
  await page.locator('form[action$="/group/storeapprove"] button[type="submit"]').click();
  await expect(page).toHaveURL(new RegExp('/domainview/' + groupId.replaceAll('.', '\\.').replaceAll('/', '\\/') + '$'));

  // The member now sees an active membership and can leave; the pending state is gone.
  await memberPage.goto('/domainview/' + groupId);
  await expect(memberPage.locator('form[action$="/group/' + groupId + '/quitgroup"]')).toBeVisible();
  await expect(memberPage.locator('form[action$="/group/' + groupId + '/joingroup"]')).toHaveCount(0);

  await memberContext.close();
});
