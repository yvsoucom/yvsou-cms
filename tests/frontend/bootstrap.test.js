/*
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { describe, expect, it } from 'vitest';

describe('frontend bootstrap', () => {
    it('exposes Axios and sets the XMLHttpRequest header', async () => {
        await import('../../resources/js/bootstrap.js');

        expect(window.axios).toBeDefined();
        expect(window.axios.defaults.headers.common['X-Requested-With'])
            .toBe('XMLHttpRequest');
    });
});
