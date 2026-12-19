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
  'title' => 'yvsou-cms Install Wizard',
  'choose_lang' => 'Choose your language',
  'welcome' => 'Welcome to yvsou-cms Installer',
  'description' => 'This installer will guide you through the setup of your new yvsou-cms site.',
  'start' => 'Start Installation',
  'start_installation' => 'Start Installation',
  'deployment_mode' => 'Deployment Mode',
  'deployment_web' => 'Web — Laravel CMS interface only',
  'deployment_headless' => 'Headless — Vue administration + Core API (no Blade administration)',
  'deployment_both' => 'Both — complete Blade/Alpine and Vue administration',
  'deployment_mode_help' => 'Headless uses the packaged Vue administration app through Core API v1. The installer and health endpoint remain available in every mode.',

  'Database Engine' => 'Database Engine',

  'env_setup' => '1: Environment Setup',
  'admin_setup' => '2: Create Admin',
  'custom_config' => '3: Custom Configuration',

  // Environment Setup
  'app_name' => 'App Name',
  'app_url' => 'URL Site',
  'db_host' => 'Database Host',
  'db_port' => 'Database Port',
  'db_name' => 'Database Name',
  'db_user' => 'Database Username',
  'db_pass' => 'Database Password',

  // Admin Setup
  'admin_name' => 'Admin Account Name',
  'admin_email' => 'Email Address',
  'admin_password' => 'Admin Password',

  'create_admin' => 'Create Admin Account',

  // Custom Config
  'admin_super' => 'Admin Super Power?',
  'blockbot' => 'Block Bot Access  ?',
  'choose_default_language' => '🌐 Choose Default Language',
  'choose_languages' => '🌐 Choose Languages',
  'websocket enabled' => 'Enable WebSocket (for real-time features)',
  // Button
  'create_config' => 'Create Config',

  // Language Names (optional, if used elsewhere)
  'lang_en' => '🇺🇸 English',
  'lang_zh' => '🇨🇳 中文',
  'lang_ja' => '🇯🇵 日本語',
  'lang_fr' => '🇫🇷 Français',

  'install_complete_title' => 'Installation Complete',
  'install_complete_message' => 'Your yvsou-cms has been successfully installed.',
  'goto_home' => 'Go to Homepage',
  'goto_admin' => 'Login to Admin',
  'security_note' => 'For security, do not delete the installed.lock file.',

  'Step 2: Setup Guide' => 'Step 2: Setup Guide',
  'Please make sure your database and environment are ready. Please backup your database first.
            After reading, click “Next” to run the migrations and setup your admin account.' => 'Please make sure your database and environment are ready. Please backup your database first.
            After reading, click “Next” to run the migrations and setup your admin account.',
  'Next' => 'Next',


  'migration_page_title' => 'Database setup',
  'migration_step' => 'Database setup',
  'preparing_database' => 'Preparing your database',
  'migration_intro' => 'Please keep this page open while YVSOU CMS creates or updates the database tables. This may take a few moments.',
  'migration_running' => 'Running database migrations. Please wait…',
  'migration_failed' => 'Database migration could not be completed.',
  'migration_retry' => 'Try migration again',
  'migration_keep_open' => 'Do not close or refresh this page while the migration is running.',
  'migration_unexpected_response' => 'The server returned an unexpected response. Please review the application log.',
  'migration_redirect_error' => 'Migration completed, but the next installation page could not be opened.',
  'migration_unexpected_error' => 'An unexpected error occurred. Please try again.',
  'migration_completed' => 'Database migration completed. Redirecting…',

  'environment_setup_title' => 'Environment configuration',
  'environment_setup_intro' => 'Configure the site, deployment mode, database connection, and optional features before creating the database tables.',
  'configuration_errors_title' => 'Please review the following settings:',
  'general_settings' => 'General settings',
  'database_settings' => 'Database settings',
  'database_engine_help' => 'Choose the database server used by this installation.',
  'database_name_help' => 'For SQLite, enter a file name (for example, database.sqlite). For MySQL or PostgreSQL, enter the database name created by your hosting administrator.',
  'sqlite_help' => 'SQLite stores the database in the application storage/sqlite directory. Host, port, username, and password are not needed.',
  'optional_settings' => 'Optional settings',
  'languages_help' => 'Select one or more supported languages. The default language is included automatically.',
  'continue_to_database' => 'Save settings and continue',


  'admin_setup_title' => 'Create your administrator account',
  'admin_setup_intro' => 'This account manages your CMS. Use a unique email address and a strong password that you do not use on other sites.',
  'admin_errors_title' => 'Please correct the following:',
  'admin_password_confirmation' => 'Confirm administrator password',
  'admin_password_help' => 'At least 12 characters. A mix of uppercase and lowercase letters, numbers, and symbols is recommended.',
  'admin_password_confirmation_help' => 'Enter the same password again to avoid typing mistakes.',
  'admin_password_security_note' => 'Your password is never restored into the form or stored by the password-strength guidance.',
  'show_password' => 'Show',
  'hide_password' => 'Hide',
  'password_strength' => 'Password strength',
  'password_strength_empty' => 'Password strength guidance (advisory only).',
  'password_strength_weak' => 'Strength: weak',
  'password_strength_fair' => 'Strength: fair',
  'password_strength_good' => 'Strength: good',
  'password_strength_strong' => 'Strength: strong',
  'password_confirmation_mismatch' => 'The password confirmation does not match.',


  'completion_mode_label' => 'Selected deployment mode',
  'completion_next_steps_title' => 'Continue to your site',
  'completion_security_title' => 'Recommended security steps',
  'completion_headless_note' => 'The Vue administration app is available at /admin-vue/ and uses Core API v1. Blade administration is disabled.',
  'completion_web_note' => 'The Laravel CMS web interface is enabled. REST API endpoints are disabled in this mode.',
  'completion_both_note' => 'Both complete administration frontends (Blade/Alpine and Vue) and Core API v1 are enabled.',
  'completion_api_docs' => 'Open API specification',
  'completion_health_check' => 'Check service health',
  'completion_https_note' => 'Use HTTPS in production and configure your trusted proxy and domain settings correctly.',
  'completion_backup_note' => 'Set up regular, tested backups of your database and uploaded files.',
  'completion_credentials_note' => 'Keep administrator credentials private and use a unique, strong password.',

    'finalizing_title' => 'Complete installation',
    'finalizing_description' => 'Your administrator account has been verified. Submit this form to run the final migration check and secure the installation.',
    'finalize_button' => 'Complete installation',
];
