/*
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

const adminEmail = 'e2e-admin@example.test';
const password = 'SecureE2EBrowserPass!2026';

async function signInAsAdministrator(page) {
    await page.goto('/login');
    await page.locator('#email').fill(adminEmail);
    await page.locator('#password').fill(password);
    await page.locator('form[method="POST"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);
}

test('public header mobile navigation opens and closes accessibly', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');

    const disclosure = page.locator('#mobile-navigation');
    const toggle = disclosure.locator('summary');
    const menu = page.locator('#mobile-primary-navigation');

    await expect(toggle).toBeVisible();
    await expect(disclosure).not.toHaveAttribute('open', '');
    await expect(menu).toBeHidden();

    await toggle.click();
    await expect(disclosure).toHaveAttribute('open', '');
    await expect(menu).toBeVisible();
    await expect(menu.locator('a[href*="/domainview/"], a[href*="/domainview?"]').first()).toBeVisible();

    await toggle.click();
    await expect(disclosure).not.toHaveAttribute('open', '');
    await expect(menu).toBeHidden();

    const dimensions = await page.evaluate(() => ({
        viewport: document.documentElement.clientWidth,
        content: document.documentElement.scrollWidth,
    }));
    expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
});

test('administrator workspace has responsive navigation without the public header', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signInAsAdministrator(page);

    await expect(page.locator('.admin-shell')).toBeVisible();
    await expect(page.locator('.admin-sidebar')).toBeVisible();
    await expect(page.locator('.admin-topbar')).toBeVisible();
    await expect(page.locator('.admin-sidebar a[href$="/admin/plugins"]')).toBeVisible();
    await expect(page.locator('body > header')).toHaveCount(0);

    const dimensions = await page.evaluate(() => ({
        viewport: document.documentElement.clientWidth,
        content: document.documentElement.scrollWidth,
    }));
    expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
});
