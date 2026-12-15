/*
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

test.describe('guest authentication page', () => {
    test('renders the login form and its essential controls', async ({ page }) => {
        const response = await page.goto('/login');

        expect(response, 'the login route should return an HTTP response').not.toBeNull();
        expect(response.status()).toBe(200);
        await expect(page.locator('#email')).toBeVisible();
        await expect(page.locator('#email')).toHaveAttribute('type', 'email');
        await expect(page.locator('#password')).toBeVisible();
        await expect(page.locator('#password')).toHaveAttribute('type', 'password');
        await expect(page.locator('#remember_me')).toBeVisible();
        await expect(page.locator('form[method="POST"]')).toHaveCount(1);
    });

    test('navigates from login to password recovery', async ({ page }) => {
        await page.goto('/login');
        const recoveryLink = page.locator('a[href*="forgot-password"]');

        await expect(recoveryLink).toBeVisible();
        await recoveryLink.click();
        await expect(page).toHaveURL(/forgot-password$/);
        await expect(page.locator('input[type="email"]')).toBeVisible();
    });

    test('rejects invalid credentials and returns the guest to login', async ({ page }) => {
        await page.goto('/login');
        await page.locator('#email').fill('missing-user@example.test');
        await page.locator('#password').fill('not-a-valid-password');
        await page.locator('form[method="POST"]').getByRole('button').click();

        await expect(page).toHaveURL(/login$/);
        await expect(page.locator('body')).toContainText(/credentials/i);
        await expect(page.locator('#email')).toHaveValue('missing-user@example.test');
    });
});
