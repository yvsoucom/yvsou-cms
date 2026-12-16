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

  const visibilityCard = page.locator('section[aria-labelledby="domain-visibility-heading"]');
  const makePrivate = visibilityCard.locator('form[action$="/group/setprivate"] button[type="submit"]');
  if (await makePrivate.count()) {
    await expect(makePrivate).toBeVisible();
    await makePrivate.click();
    await expect(page.locator('body')).toContainText('You have setprivate.');
  }

  const makePublicTrigger = visibilityCard.locator('button').first();
  await expect(makePublicTrigger).toBeVisible();
  await makePublicTrigger.click();

  const makePublicDialog = page.getByRole('dialog', { name: 'Make this domain public?' });
  await expect(makePublicDialog).toBeVisible();
  const makePublicForm = makePublicDialog.locator('form[action$="/group/setpublic"]');
  await expect(makePublicForm.locator('input[name="groupid"]')).toHaveValue(groupId);
  await makePublicForm.getByRole('button').last().click();
  await expect(makePublicDialog).toBeHidden();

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

  const leaveTrigger = memberPage.locator('.domain-membership-actions > div > button[type="button"]');
  await expect(leaveTrigger).toBeVisible();
  await leaveTrigger.click();
  const leaveDialog = memberPage.getByRole('dialog', { name: 'Leave this domain?' });
  await expect(leaveDialog).toBeVisible();
  const quitForm = leaveDialog.locator('form[action$="/group/' + groupId + '/quitgroup"]');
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
  await memberPage.goto('/domainview/' + groupId);
  await expect(memberPage.locator('body')).toContainText('Your join request is awaiting approval.');
  await expect(memberPage.locator('form[action$="/group/' + groupId + '/quitgroup"] button')).toContainText('Cancel Join Request');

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
  await expect(memberPage.locator('.domain-membership-actions > div > button[type="button"]')).toBeVisible();
  await expect(memberPage.locator('form[action$="/group/' + groupId + '/joingroup"]')).toHaveCount(0);

  // Exercise the manager's broadcast-message form through the group menu.
  await page.locator('button').filter({ hasText: '👥' }).click();
  await page.locator('form[action$="/group/groupmessage"] button[type="submit"]').click();
  await expect(page.locator('form[action$="/group/castmessagestore"]')).toBeVisible();
  await page.locator('#message').fill('E2E group broadcast message');
  await page.locator('form[action$="/group/castmessagestore"] button[type="submit"]').click();
  await expect(page.locator('body')).toContainText('Broadcast message sent!');

  // Select the newly approved active member and send a direct group message.
  await page.locator('button').filter({ hasText: '👥' }).click();
  await page.locator('form[action$="/group/sendMessage2Users"] button[type="submit"]').click();
  const activeMemberRow = page.locator('tr').filter({ hasText: 'e2e-member@example.test' });
  await expect(activeMemberRow).toBeVisible();
  await activeMemberRow.locator('input[name="selected_users[]"]').check();
  await page.locator('form[action$="/group/editmessage"] button[type="submit"]').click();
  await expect(page.locator('form[action$="/group/messagestore"]')).toBeVisible();
  await page.locator('#message').fill('E2E direct group message');
  await page.locator('form[action$="/group/messagestore"] button[type="submit"]').click();
  await expect(page.locator('body')).toContainText('Broadcast message sent!');

  await memberContext.close();
});


test('member with a restricted group membership sees status without join or leave controls', async ({ browser }) => {
  const restrictedContext = await browser.newContext();
  const restrictedPage = await restrictedContext.newPage();
  await restrictedPage.goto('/login');
  await restrictedPage.locator('#email').fill('e2e-blocked@example.test');
  await restrictedPage.locator('#password').fill('SecureE2EBrowserPass!2026');
  await restrictedPage.locator('form[method="POST"] button[type="submit"]').click();
  await expect(restrictedPage).toHaveURL(/dashboard$/);

  await restrictedPage.goto('/domainview/root.987654321');
  await expect(restrictedPage.locator('body')).toContainText('Your membership is blocked.');
  await expect(restrictedPage.locator('form[action$="/group/root.987654321/joingroup"]')).toHaveCount(0);
  await expect(restrictedPage.locator('form[action$="/group/root.987654321/quitgroup"]')).toHaveCount(0);

  await restrictedContext.close();
});

test('domain workspace presents a responsive overview and preserves domain actions', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/login');
  await page.locator('#email').fill('e2e-owner@example.test');
  await page.locator('#password').fill('SecureE2EBrowserPass!2026');
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);

  await page.goto('/domainview/root.987654321');

  await expect(page.locator('.domain-workspace')).toBeVisible();
  await expect(page.locator('.domain-title')).toBeVisible();
  await expect(page.locator('.domain-id-row')).toContainText('root.987654321');
  await expect(page.locator('#view-post-form')).toBeVisible();
  await expect(page.locator('#create-post-form')).toBeVisible();
  await expect(page.locator('.domain-stat-grid')).toBeVisible();
  await expect(page.locator('.domain-toolbar .domain-menu-trigger')).toHaveCount(2);
  await expect(page.locator('#domain-subdomains-heading')).toBeVisible();

  const dimensions = await page.evaluate(() => ({
    viewport: document.documentElement.clientWidth,
    content: document.documentElement.scrollWidth,
  }));
  expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
});
