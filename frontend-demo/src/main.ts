// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: MIT
import { createApp } from 'vue';
import App from './App.vue';
import { router } from './router';
import './style.css';
import './mobile-navigation.css';
createApp(App).use(router).mount('#app');
