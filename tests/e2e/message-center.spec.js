/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('a visitor can open the message center from the site navigation', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/');

    const messageLink = page.locator('nav a[href="/message/index"]').first();
    await expect(messageLink).toBeVisible();
    await messageLink.click();

    await expect(page).toHaveURL(/\/message\/index$/);
    await expect(page.locator('body')).toContainText(/message|消息/i);
    await expect(page.locator('a[href="/"]')).toBeVisible();
});
