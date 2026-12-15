/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('administrator opens the user center while a regular user is denied', async ({ page, browser }) => {
    await page.goto('/login');
    await page.locator('#email').fill('e2e-admin@example.test');
    await page.locator('#password').fill('SecureE2EBrowserPass!2026');
    await page.locator('form[method="POST"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);

    const userCenterLink = page.locator('a[href$="/admin/usercenter"]');
    await expect(userCenterLink).toBeVisible();
    await userCenterLink.click();
    await expect(page).toHaveURL(/\/admin\/usercenter$/);
    await expect(page.locator('body')).toBeVisible();

    const memberContext = await browser.newContext();
    try {
        const memberPage = await memberContext.newPage();
        await memberPage.goto('/login');
        await memberPage.locator('#email').fill('e2e-member@example.test');
        await memberPage.locator('#password').fill('SecureE2EBrowserPass!2026');
        await memberPage.locator('form[method="POST"] button[type="submit"]').click();
        await expect(memberPage).toHaveURL(/dashboard$/);
        await expect(memberPage.locator('a[href$="/admin/usercenter"]')).toHaveCount(0);

        const denied = await memberPage.goto('/admin/usercenter');
        expect(denied.status()).toBe(403);
    } finally {
        await memberContext.close();
    }
});
