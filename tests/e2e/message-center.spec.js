/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('a visitor can open and use the message center page in a browser', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    const response = await page.goto('/message/index');

    expect(response, 'the message center route should return an HTTP response').not.toBeNull();
    expect(response.status()).toBe(200);
    await expect(page.locator('table')).toHaveCount(1);
    await expect(page.locator('a[href="/"]').last()).toBeVisible();
});
