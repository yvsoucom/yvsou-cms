/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

const password = 'SecureE2EBrowserPass!2026';

async function login(page) {
    await page.goto('/login');
    await page.locator('#email').fill('e2e-member@example.test');
    await page.locator('#password').fill(password);
    await page.locator('form[method="POST"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);
}

test.describe('search browser workflow', () => {
    test('member submits public keyword search and sees the results page', async ({ page }) => {
        await login(page);
        await page.goto('/');

        const keyword = page.locator('#keyword');
        await expect(keyword).toBeVisible();
        await keyword.fill(`e2e-no-match-${Date.now()}`);
        await page.locator('button[name="action"][value="keyword"]').click();

        await expect(page).toHaveURL(/search\/keyword$/);
        await expect(page.getByRole('heading', { name: 'Found articles' })).toBeVisible();
        await expect(page.getByText('Found 0 items')).toBeVisible();
    });

    test('member can submit personal keyword search', async ({ page }) => {
        await login(page);
        await page.goto('/');

        const keyword = page.locator('#mykeyword');
        await expect(keyword).toBeVisible();
        await keyword.fill(`e2e-private-no-match-${Date.now()}`);
        await page.locator('button[name="action"][value="mykeyword"]').click();

        await expect(page).toHaveURL(/search\/keyword$/);
        await expect(page.getByRole('heading', { name: 'Found my articles' })).toBeVisible();
        await expect(page.getByText('Found 0 items')).toBeVisible();
    });

    test('search controls remain within a narrow mobile viewport', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await login(page);
        await page.goto('/');

        await expect(page.locator('#keyword')).toBeVisible();
        await expect(page.locator('#mykeyword')).toBeVisible();
        const dimensions = await page.evaluate(() => ({
            viewport: document.documentElement.clientWidth,
            content: document.documentElement.scrollWidth,
        }));
        expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
    });
});
