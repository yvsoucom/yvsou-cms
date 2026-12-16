/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('owner creates, edits, comments, restores, copies, and moves posts through the browser', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#email').fill('e2e-owner@example.test');
  await page.locator('#password').fill('SecureE2EBrowserPass!2026');
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);

  const sourceGroup = 'root.987654321';
  const destinationGroup = 'root.987654322';
  await page.goto('/post/postview/' + sourceGroup);
  await page.getByRole('link', { name: 'E2E seeded post' }).click();
  await expect(page.locator('body')).toContainText('Seeded browser-test content.');

  await page.goto('/post/create/' + sourceGroup);
  await page.locator('#title').fill('Browser-created post');
  await page.locator('#ys_editor').fill('<p>Created through a real browser interaction.</p>');
  await page.locator('form[action$="/post/store"] button[type="submit"]').click();
  await expect(page.locator('body')).toContainText('Created through a real browser interaction.');
  const createdPostId = page.url().split('/').pop();

  await page.getByRole('button', { name: /Actions/i }).click();
  await page.locator('a[href*="/post/edit/"]').click();
  await expect(page.locator('#title')).toHaveValue('Browser-created post');
  await page.locator('#title').fill('Browser-edited post');
  await page.locator('#ys_editor').fill('<p>Updated through the browser editor.</p>');
  await page.locator('form[action$="/post/update"] button[type="submit"]').click();
  await expect(page.locator('body')).toContainText('Updated through the browser editor.');

  await page.getByRole('button', { name: 'Reply', exact: true }).click();
  const commentForm = page.locator('.comment-reply-form');
  await expect(commentForm).toBeVisible();
  await commentForm.locator('textarea[name="comment_content"]').fill('A browser-submitted comment.');
  await commentForm.getByRole('button', { name: /submit/i }).click();
  await expect(page.locator('body')).not.toContainText('A browser-submitted comment.');

  // The post owner reviews and approves the pending comment in the moderation queue.
  await page.getByRole('button', { name: /Actions/i }).click();
  await page.locator('a[href*="/post/comments/"][href$="/moderation"]').click();
  const pendingComment = page.locator('[data-comment-id]').filter({ hasText: 'A browser-submitted comment.' });
  await expect(pendingComment).toBeVisible();
  await pendingComment.getByRole('button', { name: 'Approve' }).click();
  await expect(page.locator('body')).toContainText('There are no comments awaiting moderation.');

  // Approved comments are now visible on the public post page.
  await page.goto('/post/index/' + sourceGroup + '/' + createdPostId);
  await expect(page.locator('body')).toContainText('A browser-submitted comment.');

  // A second pending comment can be rejected and must remain hidden publicly.
  await page.getByRole('button', { name: 'Reply', exact: true }).first().click();
  const rejectedForm = page.locator('.comment-reply-form').first();
  await rejectedForm.locator('textarea[name="comment_content"]').fill('A browser-rejected comment.');
  await rejectedForm.getByRole('button', { name: /submit/i }).click();
  await expect(page.locator('body')).not.toContainText('A browser-rejected comment.');
  await page.getByRole('button', { name: /Actions/i }).click();
  await page.locator('a[href*="/post/comments/"][href$="/moderation"]').click();
  const rejectedPendingComment = page.locator('[data-comment-id]').filter({ hasText: 'A browser-rejected comment.' });
  await rejectedPendingComment.getByRole('button', { name: 'Reject' }).click();
  await expect(page.locator('body')).toContainText('There are no comments awaiting moderation.');
  await page.goto('/post/index/' + sourceGroup + '/' + createdPostId);
  await expect(page.locator('body')).not.toContainText('A browser-rejected comment.');

  // Reload the post detail page before using its action menu and revision modal.
  await page.goto('/post/index/' + sourceGroup + '/' + createdPostId);
  await expect(page.locator('body')).toContainText('A browser-submitted comment.');

  // Read the revision history and restore the earlier saved version.
  await page.getByRole('button', { name: /Actions/i }).click();
  await page.locator('button[onclick*="reversionModalInstance"]').click();
  const historyResponse = await page.waitForResponse(response =>
    response.url().includes('/post/' + createdPostId + '/reversions-json') && response.status() === 200
  );
  const history = await historyResponse.json();
  expect(history.reversions.length).toBeGreaterThanOrEqual(2);
  const historyModal = page.locator('div.fixed.inset-0');
  const originalRevision = historyModal.locator('li').filter({ hasText: 'Browser-created post' });
  await expect(originalRevision).toBeVisible();
  page.once('dialog', dialog => dialog.accept());
  const [restoreResponse] = await Promise.all([
    page.waitForResponse(response =>
      response.url().includes('/post/restore/') && response.request().method() === 'POST'
    ),
    originalRevision.getByRole('button', { name: /restore/i }).click(),
  ]);
  expect(restoreResponse.status()).toBe(200);
  await expect(page.locator('body')).toContainText('Created through a real browser interaction.');

  // Copy the restored post to the second domain.
  await page.getByRole('button', { name: /Actions/i }).click();
  await page.locator('a[href*="/post/copygroup/"]').click();
  await page.locator('#editor').fill(destinationGroup);
  await page.locator('#copypostlink button[type="submit"]').click();
  await expect(page).toHaveURL(new RegExp('/post/index/' + destinationGroup + '/' + createdPostId + '$'));
  await expect(page.locator('body')).toContainText('Browser-created post');

  // Move a different post and verify it is removed from the source listing.
  await page.goto('/post/postview/' + sourceGroup);
  await page.getByRole('link', { name: 'E2E movable post' }).click();
  const movablePostId = page.url().split('/').pop();
  await page.getByRole('button', { name: /Actions/i }).click();
  await page.locator('a[href*="/post/movegroup/"]').click();
  await page.locator('#desgroupid').fill(destinationGroup);
  await page.locator('#movepostlink button[type="submit"]').click();
  await expect(page).toHaveURL(new RegExp('/post/index/' + destinationGroup + '/' + movablePostId + '$'));
  await expect(page.locator('body')).toContainText('Seeded post for the browser move workflow.');

  await page.goto('/post/postview/' + sourceGroup);
  await expect(page.getByRole('link', { name: 'E2E movable post' })).toHaveCount(0);
  await page.goto('/post/postview/' + destinationGroup);
  await expect(page.getByRole('link', { name: 'Browser-created post' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'E2E movable post' })).toBeVisible();
});


test('ALIST preference toggles and persists across page reloads', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#email').fill('e2e-owner@example.test');
  await page.locator('#password').fill('SecureE2EBrowserPass!2026');
  await page.locator('form[method="POST"] button[type="submit"]').click();
  await expect(page).toHaveURL(/dashboard$/);

  await page.goto('/post/postview/root.987654321');
  const toggle = page.locator('form[action$="/toggle/alist"] button[type="submit"]');
  await expect(toggle).toBeVisible();

  const initialLabel = (await toggle.innerText()).trim();
  const nextLabel = initialLabel.includes('ON') ? 'ALIST: OFF' : 'ALIST: ON';

  await toggle.click();
  await expect(page.locator('form[action$="/toggle/alist"] button[type="submit"]')).toContainText(nextLabel);

  // Navigate to the same list route again to verify the cookie-backed state on a fresh request.
  await page.goto('/post/postview/root.987654321');
  await expect(page.locator('form[action$="/toggle/alist"] button[type="submit"]')).toContainText(nextLabel);

  await page.locator('form[action$="/toggle/alist"] button[type="submit"]').click();
  await page.goto('/post/postview/root.987654321');
  await expect(page.locator('form[action$="/toggle/alist"] button[type="submit"]')).toContainText(initialLabel);
});
