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
  'title' => 'yvsou-cms インストールウィザード',
  'choose_lang' => '言語を選択してください',
  'welcome' => 'yvsou-cms インストーラーへようこそ',
  'description' => 'このインストーラーは、新しい yvsou-cms サイトのセットアップをガイドします。',
  'start' => 'インストール開始',
  'start_installation' => 'インストール開始',
  'deployment_mode' => 'デプロイモード',
  'deployment_web' => 'Web — Laravel CMS のウェブ画面のみ',
  'deployment_headless' => 'ヘッドレス — Vue 管理画面 + Core API（Blade 管理画面なし）',
  'deployment_both' => '両方 — Blade/Alpine と Vue の完全な管理画面',
  'deployment_mode_help' => 'ヘッドレスモードでは Vue 管理画面と Core API v1 を使用します。どのモードでもインストーラーとヘルスチェックは利用できます。',

  'Database Engine' => 'データベースエンジン',


  'env_setup' => '1：環境設定',
  'admin_setup' => '2：管理者作成',
  'custom_config' => '3：カスタム設定',


  'app_name' => 'アプリ名',
  'app_url' => 'サイトURL',
  'db_host' => 'データベースホスト',
  'db_port' => 'データベースポート',
  'db_name' => 'データベース名',
  'db_user' => 'データベースユーザー名',
  'db_pass' => 'データベースパスワード',

  'admin_name' => '管理者アカウント名',
  'admin_email' => 'メールアドレス',
  'admin_password' => '管理者パスワード',
  'create_admin' => '管理者アカウントを作成',

  'admin_super' => '管理者にスーパーパワーを付与しますか？',
  'blockbot' => 'ボットアクセスをブロックしますか？',
  'choose_default_language' => '🌐 デフォルト言語を選択',
  'choose_languages' => '🌐 使用可能な言語を選択',
  'websocket enabled' => 'WebSocketを有効にする（リアルタイム機能用）',

  'create_config' => '構成を作成',

  'lang_en' => '🇺🇸 英語',
  'lang_zh' => '🇨🇳 中国語',
  'lang_ja' => '🇯🇵 日本語',
  'lang_fr' => '🇫🇷 フランス語',

  'install_complete_title' => 'インストール完了',
  'install_complete_message' => 'yvsou-cms のインストールが正常に完了しました。',
  'goto_home' => 'ホームページへ',
  'goto_admin' => '管理者ログイン',
  'security_note' => 'セキュリティのため、installed.lock ファイルを削除しないでください。',

  'Step 2: Setup Guide' => 'ステップ2：セットアップガイド',
  'Please make sure your database and environment are ready. Please backup your database first.
            After reading, click “Next” to run the migrations and setup your admin account.'
  => 'データベースと環境が準備できていることを確認してください。まずデータベースをバックアップしてください。内容を読んだ後、「次へ」をクリックしてマイグレーションを実行し、管理者アカウントを設定してください。',
  'Next' => '次へ',
  'migration_page_title' => 'データベース設定',
  'migration_step' => 'データベース設定',
  'preparing_database' => 'データベースを準備しています',
  'migration_intro' => 'YVSOU CMS がデータベーステーブルを作成または更新しています。このページを開いたままお待ちください。',
  'migration_running' => 'データベースのマイグレーションを実行しています。しばらくお待ちください…',
  'migration_failed' => 'データベースのマイグレーションを完了できませんでした。',
  'migration_retry' => 'マイグレーションを再試行',
  'migration_keep_open' => 'マイグレーション中は、このページを閉じたり更新したりしないでください。',
  'migration_unexpected_response' => 'サーバーから予期しない応答がありました。アプリケーションログを確認してください。',
  'migration_redirect_error' => 'マイグレーションは完了しましたが、次のインストールページを開けませんでした。',
  'migration_unexpected_error' => '予期しないエラーが発生しました。もう一度お試しください。',
  'migration_completed' => 'データベースのマイグレーションが完了しました。リダイレクトしています…',

  'environment_setup_title' => '環境設定',
  'environment_setup_intro' => 'データベーステーブルを作成する前に、サイト、デプロイモード、データベース接続、オプション機能を設定してください。',
  'configuration_errors_title' => '次の設定を確認してください：',
  'general_settings' => '基本設定',
  'database_settings' => 'データベース設定',
  'database_engine_help' => 'このインストールで使用するデータベースエンジンを選択してください。',
  'database_name_help' => 'SQLite ではデータベースファイル名（例：database.sqlite）を入力してください。MySQL または PostgreSQL では管理者が作成したデータベース名を入力してください。',
  'sqlite_help' => 'SQLite データベースはアプリケーションの storage/sqlite ディレクトリに保存されます。ホスト、ポート、ユーザー名、パスワードは不要です。',
  'optional_settings' => 'オプション設定',
  'languages_help' => '対応言語を1つ以上選択してください。デフォルト言語は自動的に含まれます。',
  'continue_to_database' => '設定を保存して続行',


  'admin_setup_title' => '管理者アカウントの作成',
  'admin_setup_intro' => 'このアカウントで CMS を管理します。専用のメールアドレスと、他のサイトで使い回していない強力なパスワードを使用してください。',
  'admin_errors_title' => '次の項目を修正してください：',
  'admin_password_confirmation' => '管理者パスワードの確認',
  'admin_password_help' => '12文字以上にしてください。大文字・小文字・数字・記号の組み合わせを推奨します。',
  'admin_password_confirmation_help' => '入力ミスを防ぐため、同じパスワードをもう一度入力してください。',
  'admin_password_security_note' => 'パスワードがフォームに再表示されたり、強度ガイドに保存されたりすることはありません。',
  'show_password' => '表示',
  'hide_password' => '非表示',
  'password_strength' => 'パスワードの強度',
  'password_strength_empty' => 'パスワード強度の目安（参考情報）。',
  'password_strength_weak' => '強度：弱い',
  'password_strength_fair' => '強度：普通',
  'password_strength_good' => '強度：良好',
  'password_strength_strong' => '強度：強い',
  'password_confirmation_mismatch' => '確認用パスワードが一致しません。',


  'completion_mode_label' => '選択されたデプロイモード',
  'completion_next_steps_title' => 'サイトへ進む',
  'completion_security_title' => '推奨されるセキュリティ対策',
  'completion_headless_note' => 'Vue 管理画面は /admin-vue/ から利用でき、Core API v1 を使用します。Blade 管理画面は無効です。',
  'completion_web_note' => 'Laravel CMS のウェブ画面が有効です。このモードでは REST API エンドポイントは無効になります。',
  'completion_both_note' => 'Blade/Alpine と Vue の両方の完全な管理画面、および Core API v1 が有効です。',
  'completion_api_docs' => 'API 仕様を開く',
  'completion_health_check' => 'サービスの状態を確認',
  'completion_https_note' => '本番環境では HTTPS を使用し、信頼できるプロキシとドメイン設定を正しく構成してください。',
  'completion_backup_note' => 'データベースとアップロードファイルの定期バックアップを設定し、復元可能であることを確認してください。',
  'completion_credentials_note' => '管理者の認証情報を安全に保管し、他のサイトで使い回していない強力なパスワードを使用してください。',

    'finalizing_title' => 'インストールを完了',
    'finalizing_description' => '管理者アカウントを確認しました。このフォームを送信して最終マイグレーション確認を行い、インストーラーをロックしてください。',
    'finalize_button' => 'インストールを完了',
];
