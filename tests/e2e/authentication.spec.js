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

test.describe('human verification browser journey', () => {
    test('renders a CAPTCHA challenge and rejects an incorrect answer', async ({ page }) => {
        const response = await page.goto('/verify');

        expect(response).not.toBeNull();
        expect(response.status()).toBe(200);
        const captchaImage = page.locator('img[alt="CAPTCHA challenge"]');
        await expect(captchaImage).toBeVisible();
        const initialCaptchaSource = await captchaImage.getAttribute('src');
        await page.getByRole('button', { name: 'Reload' }).click();
        await expect(captchaImage).not.toHaveAttribute('src', initialCaptchaSource);

        const answer = page.locator('input[name="captcha"]');
        const dragConfirmation = page.locator('input[name="drag_verified"]');
        await expect(answer).toBeVisible();
        await expect(answer).toHaveAttribute('required', '');
        await expect(dragConfirmation).toHaveAttribute('required', '');

        await answer.fill('definitely-not-the-displayed-answer');
        await dragConfirmation.check();
        await page.locator('form[action$="/verify"] button[type="submit"]').click();

        await expect(page).toHaveURL(/\/verify$/);
        await expect(page.locator('form[action$="/verify"]')).toBeVisible();
        await expect(page.locator('form[action$="/verify"] p').filter({ hasText: /captcha/i })).toBeVisible();
        await expect(page.locator('input[name="captcha"]')).toHaveValue('');
    });
});

test.describe('registered user browser journey', () => {
    test('registers a user, opens the dashboard, and hides administrator-only navigation', async ({ page }) => {
        const uniqueSuffix = `${Date.now()}-${Math.floor(Math.random() * 100000)}`;
        const email = `browser-${uniqueSuffix}@example.test`;

        await page.goto('/register');
        await expect(page.locator('#name')).toBeVisible();
        await page.locator('#name').fill(`Browser Test User ${uniqueSuffix}`);
        await page.locator('#email').fill(email);
        await page.locator('#password').fill('SecureBrowserPass!2026');
        await page.locator('#password_confirmation').fill('SecureBrowserPass!2026');
        const [registrationResponse] = await Promise.all([
            page.waitForResponse(response =>
                response.url().endsWith('/register') && response.request().method() === 'POST'
            ),
            page.locator('form[action*="/register"] button[type="submit"]').click(),
        ]);
        expect(registrationResponse.status()).toBe(302);
        await expect(page).toHaveURL(/dashboard$/);
        await expect(page.getByRole('heading', { level: 2 })).toBeVisible();
        await expect(page.locator('a[href$="/admin/usercenter"]')).toHaveCount(0);
        await expect(page.locator('a[href$="/admin/plugins"]')).toHaveCount(0);

        const restrictedResponse = await page.goto('/admin/usercenter');
        expect(restrictedResponse.status()).toBe(403);

        const broadcastResponse = await page.goto('/admin/castmsg/edit');
        expect(broadcastResponse.status()).toBe(403);
    });

    test('redirects guests away from post creation and editing routes', async ({ page }) => {
        await page.goto('/post/create/root.123');
        await expect(page).toHaveURL(/login/);
        await expect(page.locator('#email')).toBeVisible();

        await page.goto('/post/edit/root.123/999999');
        await expect(page).toHaveURL(/login/);
        await expect(page.locator('#password')).toBeVisible();

        await page.goto('/post/localcreate/root.123');
        await expect(page).toHaveURL(/login/);
        await expect(page.locator('#email')).toBeVisible();
    });

    test('keeps the login form usable at a narrow mobile viewport', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/login');

        const email = page.locator('#email');
        const password = page.locator('#password');
        await expect(email).toBeVisible();
        await expect(password).toBeVisible();

        const bounds = await email.boundingBox();
        expect(bounds).not.toBeNull();
        expect(bounds.x).toBeGreaterThanOrEqual(0);
        expect(bounds.x + bounds.width).toBeLessThanOrEqual(390);

        const dimensions = await page.evaluate(() => ({
            viewport: document.documentElement.clientWidth,
            content: document.documentElement.scrollWidth,
        }));
        expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
    });

    test('supports keyboard navigation through the login controls', async ({ page }) => {
        await page.goto('/login');
        await expect(page.locator('#email')).toBeFocused();

        await page.keyboard.press('Tab');
        await expect(page.locator('#password')).toBeFocused();

        await page.keyboard.press('Tab');
        await expect(page.locator('#remember_me')).toBeFocused();

        await page.keyboard.press('Tab');
        await expect(page.locator('a[href*="forgot-password"]')).toBeFocused();

        await page.keyboard.press('Tab');
        await expect(page.locator('form[method="POST"] button[type="submit"]')).toBeFocused();
    });
});


test.describe('administration workspace browser journey', () => {
    test('renders consistent admin pages and remains usable on a mobile viewport', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/login');
        await page.locator('#email').fill('e2e-admin@example.test');
        await page.locator('#password').fill('SecureE2EBrowserPass!2026');
        await page.locator('form[method="POST"] button[type="submit"]').click();
        await expect(page).toHaveURL(/dashboard$/);

        await expect(page.locator('.admin-shell')).toBeVisible();
        await expect(page.locator('.admin-sidebar')).toBeVisible();
        await expect(page.locator('.admin-nav')).toBeVisible();
        await expect(page.locator('.admin-main')).toBeVisible();

        const adminPages = [
            ['/admin/profile/edit', 'Profile'],
            ['/admin/plugins', 'Plugin Manager'],
            ['/admin/setmail/edit', 'Mail Settings'],
            ['/admin/setcustomconfig/edit', 'Edit Pages'],
            ['/admin/castmsg/edit', 'New Platform Broadcast'],
            ['/admin/usercenter', 'User Center'],
        ];

        for (const [path, heading] of adminPages) {
            const response = await page.goto(path);
            expect(response, `the ${path} route should return an HTTP response`).not.toBeNull();
            expect(response.status()).toBe(200);
            await expect(page.locator('.admin-shell')).toBeVisible();
            await expect(page.locator('.admin-topbar')).toBeVisible();
            await expect(page.locator('.admin-main h1').first()).toBeVisible();
        }

        const dimensions = await page.evaluate(() => ({
            viewport: document.documentElement.clientWidth,
            content: document.documentElement.scrollWidth,
        }));
        expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
    });
});
