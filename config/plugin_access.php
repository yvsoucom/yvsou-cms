<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

return [
    /*
     * Explicit per-plugin operation grants.
     *
     * Empty by default. Add operation identifiers only after reviewing the
     * plugin and the Core handler's authorization/validation behavior.
     */
    'grants' => [
        // 'ReviewedPlugin' => [
        //     'read' => ['identity.current_user'],
        //     'write' => [],
        // ],
    ],
];
