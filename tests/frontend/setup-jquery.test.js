/*
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
import { describe, expect, it } from 'vitest';

describe('editor jQuery bootstrap', () => {
    it('exposes the same jQuery instance through both browser globals', async () => {
        await import('../../resources/js/setup-jquery.js');

        expect(window.$).toBeDefined();
        expect(window.jQuery).toBe(window.$);
        expect(typeof window.$.fn).toBe('object');
        expect(typeof window.$.fn.jquery).toBe('string');
    });
});
