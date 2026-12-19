/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test('ALIST preference toggles and persists across page reloads', async ({ page }) => {
    const response = await page.goto('/post/postview/root.987654321');
    expect(response).not.toBeNull();
    expect(response.status()).toBe(200);

    const toggle = page.locator('form[action$="/toggle/alist"] button[type="submit"]');
    await expect(toggle).toHaveText('ALIST: OFF');

    await toggle.click();
    await expect(page).toHaveURL(/\/post\/postview\/root\.987654321$/);
    await expect(toggle).toHaveText('ALIST: ON');

    await page.reload();
    await expect(toggle).toHaveText('ALIST: ON');

    await toggle.click();
    await expect(toggle).toHaveText('ALIST: OFF');

    await page.reload();
    await expect(toggle).toHaveText('ALIST: OFF');
});
