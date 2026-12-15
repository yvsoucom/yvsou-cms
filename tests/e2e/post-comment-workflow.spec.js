/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test.describe('authenticated post and comment browser workflow', () => {
    test('owner creates, edits, and comments on a post through the browser', async ({ page }) => {
        await page.goto('/login');
        await page.locator('#email').fill('e2e-owner@example.test');
        await page.locator('#password').fill('SecureE2EBrowserPass!2026');
        await page.locator('form[method="POST"] button[type="submit"]').click();
        await expect(page).toHaveURL(/dashboard$/);

        const groupId = 'root.987654321';
        await page.goto(`/post/postview/${groupId}`);
        await page.getByRole('link', { name: 'E2E seeded post' }).click();
        await expect(page.locator('body')).toContainText('Seeded browser-test content.');

        // Exercise the real create form and persistence through the browser.
        await page.goto(`/post/create/${groupId}`);
        await expect(page.locator('form[action$="/post/store"]')).toBeVisible();
        await page.locator('#title').fill('Browser-created post');
        await page.locator('#ys_editor').fill('<p>Created through a real browser interaction.</p>');
        await page.locator('form[action$="/post/store"] button[type="submit"]').click();
        await expect(page.locator('body')).toContainText('Created through a real browser interaction.');

        // The owner opens the action menu, edits the post, and verifies the saved content.
        await page.getByRole('button', { name: /Actions/i }).click();
        await page.locator('a[href*="/post/edit/"]').click();
        await expect(page.locator('#title')).toHaveValue('Browser-created post');
        await page.locator('#title').fill('Browser-edited post');
        await page.locator('#ys_editor').fill('<p>Updated through the browser editor.</p>');
        await page.locator('form[action$="/post/update"] button[type="submit"]').click();
        await expect(page.locator('body')).toContainText('Updated through the browser editor.');

        // Open the comment form and submit a top-level comment as the authenticated owner.
        await page.getByRole('button', { name: /Reply/i }).click();
        const commentForm = page.locator('.comment-reply-form');
        await expect(commentForm).toBeVisible();
        await commentForm.locator('textarea[name="comment_content"]').fill('A browser-submitted comment.');
        await commentForm.getByRole('button', { name: /submit/i }).click();
        await expect(page.locator('body')).toContainText('A browser-submitted comment.');


        // Load the actual revision-history modal and restore the original saved version.
        const createdPostId = page.url().split('/').pop();
        const historyButton = page.locator('button[onclick*="reversionModalInstance"]');
        await historyButton.click();
        const historyResponse = await page.waitForResponse(response =>
            response.url().includes('/post/' + createdPostId + '/reversions-json') && response.status() === 200
        );
        const historyPayload = await historyResponse.json();
        expect(historyPayload.reversions.length).toBeGreaterThanOrEqual(2);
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

        // Copy the restored post through the visible action menu and copy form.
        await page.getByRole('button', { name: /Actions/i }).click();
        await page.locator('a[href*="/post/copygroup/"]').click();
        await page.locator('#editor').fill('root.987654322');
        await page.locator('#copypostlink button[type="submit"]').click();
        await expect(page).toHaveURL(new RegExp('/post/index/root\\\\.987654322/' + createdPostId + '    });
});
));
        await expect(page.locator('body')).toContainText('Browser-created post');

        // Move a second seeded post, verifying it appears in the destination domain.
        await page.goto('/post/postview/root.987654321');
        await page.getByRole('link', { name: 'E2E movable post' }).click();
        const movablePostId = page.url().split('/').pop();
        await page.getByRole('button', { name: /Actions/i }).click();
        await page.locator('a[href*="/post/movegroup/"]').click();
        await page.locator('#desgroupid').fill('root.987654322');
        await page.locator('#movepostlink button[type="submit"]').click();
        await expect(page).toHaveURL(new RegExp('/post/index/root\\\\.987654322/' + movablePostId + '    });
});
));
        await expect(page.locator('body')).toContainText('Seeded post for the browser move workflow.');

        await page.goto('/post/postview/root.987654321');
        await expect(page.getByRole('link', { name: 'E2E movable post' })).toHaveCount(0);
        await page.goto('/post/postview/root.987654322');
        await expect(page.getByRole('link', { name: 'Browser-created post' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'E2E movable post' })).toBeVisible();
    });
});
