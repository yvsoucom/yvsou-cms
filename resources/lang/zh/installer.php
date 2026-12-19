<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary  
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */
return [
  'title' => 'yvsou-cms 安装向导',
  'choose_lang' => '选择你的语言',
  'welcome' => '欢迎使用 yvsou-cms 安装器',
  'description' => '本安装器将指导你完成 yvsou-cms 网站的配置。',
  'start' => '开始安装',
  'start_installation' => '开始安装',
  'deployment_mode' => '部署模式',
  'deployment_web' => 'Web — 仅启用 Laravel CMS 网页界面',
  'deployment_headless' => '无头模式 — Vue 管理界面 + Core API（不启用 Blade 管理界面）',
  'deployment_both' => '双模式 — 完整的 Blade/Alpine 与 Vue 管理界面',
  'deployment_mode_help' => '无头模式使用 Vue 管理界面和 Core API v1。所有模式均保留安装器和健康检查端点。',

  'Database Engine' => '数据库引擎',


  'env_setup' => '1：环境设置',
  'admin_setup' => '2：创建管理员',
  'custom_config' => '3：自定义配置',


  'app_name' => '应用名称',
  'app_url' => '网站地址',
  'db_host' => '数据库主机',
  'db_port' => '数据库端口',
  'db_name' => '数据库名称',
  'db_user' => '数据库用户名',
  'db_pass' => '数据库密码',

  'admin_name' => '管理员账户名称',
  'admin_email' => '电子邮箱地址',
  'admin_password' => '管理员密码',
  'create_admin' => '创建管理员账户',

  'admin_super' => '是否授予管理员超级权限？',
  'blockbot' => '阻止机器人访问？',
  'choose_default_language' => '🌐 选择默认语言',
  'choose_languages' => '🌐 选择支持的语言',
  'websocket enabled' => '启用 WebSocket（用于实时功能）',

  'create_config' => '创建配置',

  'lang_en' => '🇺🇸 英文',
  'lang_zh' => '🇨🇳 中文',
  'lang_ja' => '🇯🇵 日文',
  'lang_fr' => '🇫🇷 法文',

  'install_complete_title' => '安装完成',
  'install_complete_message' => '你的 yvsou-cms 已成功安装。',
  'goto_home' => '访问首页',
  'goto_admin' => '登录后台',
  'security_note' => '为安全起见，请不要删除 installed.lock 文件。',

  'Step 2: Setup Guide' => '步骤二：安装指南',
  'Please make sure your database and environment are ready. Please backup your database first.
            After reading, click “Next” to run the migrations and setup your admin account.'
  => '请确保您的数据库和环境已准备就绪。请先备份数据库。阅读后，点击“下一步”以运行迁移并设置管理员账户。',
  'Next' => '下一步',
  'migration_page_title' => '数据库设置',
  'migration_step' => '数据库设置',
  'preparing_database' => '正在准备数据库',
  'migration_intro' => 'YVSOU CMS 正在创建或更新数据库表，请保持此页面打开。此过程可能需要一些时间。',
  'migration_running' => '正在运行数据库迁移，请稍候……',
  'migration_failed' => '数据库迁移未能完成。',
  'migration_retry' => '重试数据库迁移',
  'migration_keep_open' => '迁移运行期间，请勿关闭或刷新此页面。',
  'migration_unexpected_response' => '服务器返回了意外响应，请检查应用程序日志。',
  'migration_redirect_error' => '迁移已完成，但无法打开下一步安装页面。',
  'migration_unexpected_error' => '发生意外错误，请重试。',
  'migration_completed' => '数据库迁移已完成，正在跳转……',

  'environment_setup_title' => '环境配置',
  'environment_setup_intro' => '在创建数据库表之前，请配置网站、部署模式、数据库连接和可选功能。',
  'configuration_errors_title' => '请检查以下配置：',
  'general_settings' => '基本设置',
  'database_settings' => '数据库设置',
  'database_engine_help' => '选择本次安装使用的数据库引擎。',
  'database_name_help' => 'SQLite 请填写数据库文件名（例如 database.sqlite）；MySQL 或 PostgreSQL 请填写由主机管理员创建的数据库名称。',
  'sqlite_help' => 'SQLite 数据库文件保存在应用程序的 storage/sqlite 目录中，无需填写主机、端口、用户名和密码。',
  'optional_settings' => '可选设置',
  'languages_help' => '可选择一种或多种支持的语言。默认语言会自动加入。',
  'continue_to_database' => '保存设置并继续',


  'admin_setup_title' => '创建管理员账户',
  'admin_setup_intro' => '此账户用于管理 CMS。请使用专用邮箱，并设置一个未在其他网站使用过的强密码。',
  'admin_errors_title' => '请修正以下问题：',
  'admin_password_confirmation' => '确认管理员密码',
  'admin_password_help' => '至少 12 个字符。建议混合使用大小写字母、数字和符号。',
  'admin_password_confirmation_help' => '请再次输入相同密码，以避免输入错误。',
  'admin_password_security_note' => '密码不会重新显示在表单中，也不会被密码强度提示功能保存。',
  'show_password' => '显示',
  'hide_password' => '隐藏',
  'password_strength' => '密码强度',
  'password_strength_empty' => '密码强度提示（仅供参考）。',
  'password_strength_weak' => '强度：弱',
  'password_strength_fair' => '强度：一般',
  'password_strength_good' => '强度：良好',
  'password_strength_strong' => '强度：强',
  'password_confirmation_mismatch' => '两次输入的密码不一致。',


  'completion_mode_label' => '已选择的部署模式',
  'completion_next_steps_title' => '继续访问您的站点',
  'completion_security_title' => '建议完成的安全事项',
  'completion_headless_note' => 'Vue 管理界面位于 /admin-vue/，通过 Core API v1 操作 CMS；Blade 管理界面已停用。',
  'completion_web_note' => 'Laravel CMS 网页界面已启用。在此模式下，REST API 端点会被禁用。',
  'completion_both_note' => 'Blade/Alpine 与 Vue 两套完整管理界面以及 Core API v1 均已启用。',
  'completion_api_docs' => '打开 API 规范',
  'completion_health_check' => '检查服务健康状态',
  'completion_https_note' => '生产环境请使用 HTTPS，并正确配置可信代理和域名。',
  'completion_backup_note' => '为数据库和上传文件设置定期备份，并定期验证备份可用。',
  'completion_credentials_note' => '妥善保管管理员凭据，并使用唯一且强度足够的密码。',

    'finalizing_title' => '完成安装',
    'finalizing_description' => '管理员账户已验证。提交此表单以执行最终迁移检查并锁定安装程序。',
    'finalize_button' => '完成安装',
];
