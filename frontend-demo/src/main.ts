// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: MIT
import { createApp } from 'vue';
import Root from './Root.vue';
import { router } from './router';
import './style.css';
import './mobile-navigation.css';
createApp(Root).use(router).mount('#app');
