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

    const userCenterLink = page.getByRole('link', { name: 'User center', exact: true });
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


test('administrator updates mail settings without exposing the saved SMTP password', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill('e2e-admin@example.test');
    await page.locator('#password').fill('SecureE2EBrowserPass!2026');
    await page.locator('form[method="POST"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);

    await page.goto('/admin/setmail/edit');
    const form = page.locator('form[action$="/admin/setmail/update"]');
    await expect(form).toBeVisible();
    await form.locator('[name="host"]').fill('smtp.browser-test.example');
    await form.locator('[name="port"]').fill('587');
    await form.locator('[name="encryption"]').fill('tls');
    await form.locator('[name="username"]').fill('browser-mailer@example.test');
    await form.locator('[name="password"]').fill('BrowserOnlySecret!2026');
    await form.locator('[name="from_address"]').fill('noreply@example.test');
    await form.locator('[name="from_name"]').fill('YVSOU Browser Test');
    await form.locator('button[type="submit"]').click();

    await expect(page.locator('body')).toContainText('Mail settings updated.');
    await expect(page).toHaveURL(/\/admin\/setmail\/edit$/);
    await expect(form.locator('[name="host"]')).toHaveValue('smtp.browser-test.example');
    await expect(form.locator('[name="port"]')).toHaveValue('587');
    await expect(form.locator('[name="encryption"]')).toHaveValue('tls');
    await expect(form.locator('[name="username"]')).toHaveValue('browser-mailer@example.test');
    await expect(form.locator('[name="from_address"]')).toHaveValue('noreply@example.test');
    await expect(form.locator('[name="from_name"]')).toHaveValue('YVSOU Browser Test');
    await expect(form.locator('[name="password"]')).toHaveValue('');
    await expect(page.locator('body')).not.toContainText('BrowserOnlySecret!2026');
});


test('administrator can open the plugin manager while a regular user is denied', async ({ page, browser }) => {
    await page.goto('/login');
    await page.locator('#email').fill('e2e-admin@example.test');
    await page.locator('#password').fill('SecureE2EBrowserPass!2026');
    await page.locator('form[method="POST"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);

    await page.goto('/admin/plugins');
    await expect(page.getByRole('heading', { name: /Plugin Manager/i })).toBeVisible();
    await expect(page.locator('body')).toContainText(/isolated runtime/i);
    await expect(page.locator('form[action$="/admin/plugins/upload"]')).toHaveCount(0);

    const memberContext = await browser.newContext();
    try {
        const memberPage = await memberContext.newPage();
        await memberPage.goto('/login');
        await memberPage.locator('#email').fill('e2e-member@example.test');
        await memberPage.locator('#password').fill('SecureE2EBrowserPass!2026');
        await memberPage.locator('form[method="POST"] button[type="submit"]').click();
        await expect(memberPage).toHaveURL(/dashboard$/);

        const denied = await memberPage.goto('/admin/plugins');
        expect(denied.status()).toBe(403);
    } finally {
        await memberContext.close();
    }
});


test('administrator opens custom page settings and submits a platform broadcast', async ({ page, browser }) => {
    await page.goto('/login');
    await page.locator('#email').fill('e2e-admin@example.test');
    await page.locator('#password').fill('SecureE2EBrowserPass!2026');
    await page.locator('form[method="POST"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);

    await page.goto('/admin/setcustomconfig/edit');
    const pageSettingsForm = page.locator('form[action$="/admin/setcustomconfig/update"]');
    await expect(pageSettingsForm).toBeVisible();
    for (const field of ['about', 'contact', 'terms', 'privacy']) {
        await expect(pageSettingsForm.locator(`textarea[name="${field}"]`)).toBeVisible();
        await expect(pageSettingsForm.locator(`textarea[name="${field}"]`)).not.toHaveValue('');
    }

    await page.goto('/admin/castmsg/edit');
    const broadcastForm = page.locator('form[action$="/admin/castmsg/update"]');
    await expect(broadcastForm).toBeVisible();
    await broadcastForm.locator('textarea[name="message"]').fill('Scheduled maintenance notice from browser test.');
    await broadcastForm.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/$/);
    await expect(page.locator('body')).toBeVisible();

    const memberContext = await browser.newContext();
    try {
        const memberPage = await memberContext.newPage();
        await memberPage.goto('/login');
        await memberPage.locator('#email').fill('e2e-member@example.test');
        await memberPage.locator('#password').fill('SecureE2EBrowserPass!2026');
        await memberPage.locator('form[method="POST"] button[type="submit"]').click();
        await expect(memberPage).toHaveURL(/dashboard$/);

        expect((await memberPage.goto('/admin/setcustomconfig/edit')).status()).toBe(403);
        expect((await memberPage.goto('/admin/castmsg/edit')).status()).toBe(403);
    } finally {
        await memberContext.close();
    }
});


test('guest and member see only their permitted search controls', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('#keyword')).toBeVisible();
    await expect(page.locator('#dir')).toBeVisible();
    await expect(page.locator('#mykeyword')).toHaveCount(0);
    await expect(page.locator('button[name="action"][value="mydir"]')).toHaveCount(0);

    await page.locator('#keyword').fill('no-public-search-result-unique');
    await page.locator('button[name="action"][value="keyword"]').click();
    await expect(page.getByRole('heading', { name: 'Found articles' })).toBeVisible();
    await expect(page.locator('body')).toContainText('Found 0 items');

    await page.goto('/login');
    await page.locator('#email').fill('e2e-member@example.test');
    await page.locator('#password').fill('SecureE2EBrowserPass!2026');
    await page.locator('form[method="POST"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);

    await page.goto('/');
    await expect(page.locator('#mykeyword')).toBeVisible();
    await expect(page.locator('button[name="action"][value="mydir"]')).toBeVisible();
    await expect(page.locator('button[name="action"][value="mygroup"]')).toBeVisible();

    await page.locator('#mykeyword').fill('no-personal-search-result-unique');
    await page.locator('button[name="action"][value="mykeyword"]').click();
    await expect(page.getByRole('heading', { name: 'Found my articles' })).toBeVisible();
    await expect(page.locator('body')).toContainText('Found 0 items');

    await page.goto('/');
    await page.locator('button[name="action"][value="mydir"]').click();
    await expect(page.getByRole('heading', { name: 'Found my directories' })).toBeVisible();

    await page.goto('/');
    await page.locator('button[name="action"][value="mygroup"]').click();
    await expect(page.getByRole('heading', { name: 'Found my groups' })).toBeVisible();
});
