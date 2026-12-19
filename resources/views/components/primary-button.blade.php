<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'ui-button ui-button-primary']) }}>
    {{ $slot }}
</button>
