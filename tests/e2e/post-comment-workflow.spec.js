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
    });
});
