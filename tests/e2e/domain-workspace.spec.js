/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { expect, test } from '@playwright/test';

const domainId = 'root.987654321';
const password = 'SecureE2EBrowserPass!2026';

async function signIn(page, email) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('form[method="POST"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);
}


async function registerAndSignIn(page) {
    const uniqueSuffix = `${Date.now()}-${Math.floor(Math.random() * 100000)}`;
    await page.goto('/register');
    await page.locator('#name').fill(`Domain Writer ${uniqueSuffix}`);
    await page.locator('#email').fill(`domain-writer-${uniqueSuffix}@example.test`);
    await page.locator('#password').fill(password);
    await page.locator('#password_confirmation').fill(password);
    await page.locator('form[action*="/register"] button[type="submit"]').click();
    await expect(page).toHaveURL(/dashboard$/);
}

test.describe('domain workspace browser journey', () => {
    test('shows domain identity and responsive post actions to a directory writer', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await registerAndSignIn(page);

        const response = await page.goto(`/domainview/${domainId}`);
        expect(response).not.toBeNull();
        expect(response.status()).toBe(200);

        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await expect(page.locator('.domain-id-row code')).toHaveText(domainId);
        await expect(page.locator('#create-post-form')).toBeVisible();

        // WRITEDIR permits posts, but does not grant domain-management actions.
        await expect(page.locator('a[href*="/domainview/createsub/"]')).toHaveCount(0);
        await expect(page.locator('a[href*="/domainview/editdomain/"]')).toHaveCount(0);
        await expect(page.locator(`form[action$="/domainview/${domainId}/rights"]`)).toHaveCount(0);
        await expect(page.locator('form[action*="/group/groupmessage"], form[action*="/group/sendMessage2Users"], form[action*="/group/approvegroup"]')).toHaveCount(0);
        await expect(page.locator('form[action$="/group/setprivate"]')).toHaveCount(0);
        await expect(page.locator('form[action$="/group/setpublic"]')).toHaveCount(0);

        const dimensions = await page.evaluate(() => ({
            viewport: document.documentElement.clientWidth,
            content: document.documentElement.scrollWidth,
        }));
        expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
    });

    test('shows domain-management controls to the domain owner', async ({ page }) => {
        await signIn(page, 'e2e-owner@example.test');
        const response = await page.goto(`/domainview/${domainId}`);
        expect(response).not.toBeNull();
        expect(response.status()).toBe(200);

        await expect(page.locator('.domain-menu-trigger')).toHaveCount(2);
        await page.locator('.domain-menu-trigger').first().click();
        await expect(page.locator(`a[href$="/domainview/editdomain/${domainId}"]`)).toBeVisible();
        // Close the open menu before interacting with the separate visibility card.
        await page.locator('.domain-menu-trigger').first().click();
        const visibilityCard = page.locator('section[aria-labelledby="domain-visibility-heading"]');
        const makePrivateForm = visibilityCard.locator('form[action$="/group/setprivate"]');
        const makePublicForm = visibilityCard.locator('form[action$="/group/setpublic"]');

        if (await makePrivateForm.count()) {
            await expect(makePrivateForm).toBeVisible();
        } else {
            await expect(makePublicForm).toHaveCount(1);
            await expect(makePublicForm).toBeHidden();

            const confirmationTrigger = visibilityCard.locator('button').first();
            await expect(confirmationTrigger).toBeVisible();
            await confirmationTrigger.click();

            const confirmationDialog = page.getByRole('dialog', { name: 'Make this domain public?' });
            await expect(confirmationDialog).toBeVisible();
            await expect(makePublicForm).toBeVisible();
            await expect(makePublicForm.locator('input[name="groupid"]')).toHaveValue(domainId);

            await makePublicForm.getByRole('button').first().click();
            await expect(confirmationDialog).toBeHidden();
        }
    });
});
