/*
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { describe, expect, it } from 'vitest';

describe('application bootstrap', () => {
    it('initializes Alpine and exposes it to Blade components', async () => {
        window.shouldLoadEditor = false;

        await import('../../resources/js/app.js');

        expect(window.Alpine).toBeDefined();
        expect(typeof window.Alpine.start).toBe('function');
        expect(window.axios).toBeDefined();
        expect(window.axios.defaults.headers.common['X-Requested-With'])
            .toBe('XMLHttpRequest');
    });
});
