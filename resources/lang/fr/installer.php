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
  'title' => 'Assistant d’installation de yvsou-cms',
  'choose_lang' => 'Choisissez votre langue',
  'welcome' => 'Bienvenue dans l’installateur de yvsou-cms',
  'description' => 'Cet assistant vous guidera pour configurer votre nouveau site yvsou-cms.',
  'start' => 'Commencer l’installation',
  'start_installation' => 'Commencer l’installation',
  'deployment_mode' => 'Mode de déploiement',
  'deployment_web' => 'Web — interface CMS Laravel uniquement',
  'deployment_headless' => 'Headless — administration Vue + API Core (sans administration Blade)',
  'deployment_both' => 'Les deux — administrations complètes Blade/Alpine et Vue',
  'deployment_mode_help' => 'Le mode Headless utilise l’administration Vue via Core API v1. L’installateur et le contrôle de santé restent disponibles dans tous les modes.',

  'Database Engine' => 'Moteur de base de données',


  'env_setup' => '1 : Configuration de l’environnement',
  'admin_setup' => '2 : Créer un administrateur',
  'custom_config' => '3 : Configuration personnalisée',

  'app_name' => 'Nom de l’application',
  'app_url' => 'URL du site',
  'db_host' => 'Hôte de la base de données',
  'db_port' => 'Port de la base de données',
  'db_name' => 'Nom de la base de données',
  'db_user' => 'Nom d’utilisateur de la base',
  'db_pass' => 'Mot de passe de la base',

  'admin_name' => 'Nom du compte administrateur',
  'admin_email' => 'Adresse e-mail',
  'admin_password' => 'Mot de passe administrateur',
  'create_admin' => 'Créer un compte administrateur',

  'admin_super' => 'Pouvoirs super administrateur ?',
  'blockbot' => 'Bloquer l’accès des robots ?',
  'choose_default_language' => '🌐 Choisir la langue par défaut',
  'choose_languages' => '🌐 Choisir les langues disponibles',
  'websocket enabled' => 'Activer WebSocket (pour les fonctionnalités en temps réel)',

  'create_config' => 'Créer la configuration',

  'lang_en' => '🇺🇸 Anglais',
  'lang_zh' => '🇨🇳 Chinois',
  'lang_ja' => '🇯🇵 Japonais',
  'lang_fr' => '🇫🇷 Français',

  'install_complete_title' => 'Installation terminée',
  'install_complete_message' => 'Votre yvsou-cms a été installé avec succès.',
  'goto_home' => 'Aller à l’accueil',
  'goto_admin' => 'Connexion administrateur',
  'security_note' => 'Pour des raisons de sécurité, ne supprimez pas le fichier installed.lock.',

  'Step 2: Setup Guide' => 'Étape 2 : Guide d’installation',
  'Please make sure your database and environment are ready. Please backup your database first.
            After reading, click “Next” to run the migrations and setup your admin account.'
  => 'Veuillez vous assurer que votre base de données et votre environnement sont prêts. Veuillez d’abord sauvegarder votre base de données. Après lecture, cliquez sur « Suivant » pour exécuter les migrations et configurer votre compte administrateur.',
  'Next' => 'Suivant',
  'migration_page_title' => 'Configuration de la base de données',
  'migration_step' => 'Configuration de la base de données',
  'preparing_database' => 'Préparation de votre base de données',
  'migration_intro' => 'YVSOU CMS crée ou met à jour les tables de la base de données. Veuillez laisser cette page ouverte. Cela peut prendre quelques instants.',
  'migration_running' => 'Exécution des migrations de la base de données. Veuillez patienter…',
  'migration_failed' => 'La migration de la base de données n’a pas pu être terminée.',
  'migration_retry' => 'Réessayer la migration',
  'migration_keep_open' => 'Ne fermez pas et n’actualisez pas cette page pendant la migration.',
  'migration_unexpected_response' => 'Le serveur a renvoyé une réponse inattendue. Veuillez consulter le journal de l’application.',
  'migration_redirect_error' => 'La migration est terminée, mais la page d’installation suivante n’a pas pu être ouverte.',
  'migration_unexpected_error' => 'Une erreur inattendue s’est produite. Veuillez réessayer.',
  'migration_completed' => 'Migration de la base de données terminée. Redirection…',

  'environment_setup_title' => 'Configuration de l’environnement',
  'environment_setup_intro' => 'Configurez le site, le mode de déploiement, la connexion à la base de données et les options avant de créer les tables.',
  'configuration_errors_title' => 'Veuillez vérifier les paramètres suivants :',
  'general_settings' => 'Paramètres généraux',
  'database_settings' => 'Paramètres de la base de données',
  'database_engine_help' => 'Choisissez le moteur de base de données utilisé par cette installation.',
  'database_name_help' => 'Pour SQLite, indiquez un nom de fichier (par exemple database.sqlite). Pour MySQL ou PostgreSQL, indiquez le nom de la base créée par votre administrateur.',
  'sqlite_help' => 'SQLite stocke la base dans le répertoire storage/sqlite de l’application. L’hôte, le port, le nom d’utilisateur et le mot de passe ne sont pas nécessaires.',
  'optional_settings' => 'Paramètres facultatifs',
  'languages_help' => 'Sélectionnez une ou plusieurs langues prises en charge. La langue par défaut est ajoutée automatiquement.',
  'continue_to_database' => 'Enregistrer et continuer',


  'admin_setup_title' => 'Créer votre compte administrateur',
  'admin_setup_intro' => 'Ce compte gère votre CMS. Utilisez une adresse e-mail dédiée et un mot de passe robuste que vous n’utilisez pas sur d’autres sites.',
  'admin_errors_title' => 'Veuillez corriger les éléments suivants :',
  'admin_password_confirmation' => 'Confirmer le mot de passe administrateur',
  'admin_password_help' => '12 caractères minimum. Il est recommandé de mélanger majuscules, minuscules, chiffres et symboles.',
  'admin_password_confirmation_help' => 'Saisissez à nouveau le même mot de passe pour éviter les erreurs de frappe.',
  'admin_password_security_note' => 'Votre mot de passe n’est jamais réaffiché dans le formulaire ni enregistré par l’indicateur de robustesse.',
  'show_password' => 'Afficher',
  'hide_password' => 'Masquer',
  'password_strength' => 'Robustesse du mot de passe',
  'password_strength_empty' => 'Indication de robustesse (à titre informatif).',
  'password_strength_weak' => 'Robustesse : faible',
  'password_strength_fair' => 'Robustesse : moyenne',
  'password_strength_good' => 'Robustesse : bonne',
  'password_strength_strong' => 'Robustesse : forte',
  'password_confirmation_mismatch' => 'La confirmation du mot de passe ne correspond pas.',


  'completion_mode_label' => 'Mode de déploiement sélectionné',
  'completion_next_steps_title' => 'Accéder à votre site',
  'completion_security_title' => 'Mesures de sécurité recommandées',
  'completion_headless_note' => 'L’administration Vue est disponible à /admin-vue/ via Core API v1. L’administration Blade est désactivée.',
  'completion_web_note' => 'L’interface web du CMS Laravel est activée. Dans ce mode, les points de terminaison de l’API REST sont désactivés.',
  'completion_both_note' => 'Les deux interfaces d’administration complètes (Blade/Alpine et Vue) ainsi que Core API v1 sont activées.',
  'completion_api_docs' => 'Ouvrir la spécification API',
  'completion_health_check' => 'Vérifier l’état du service',
  'completion_https_note' => 'En production, utilisez HTTPS et configurez correctement les proxys de confiance et le domaine.',
  'completion_backup_note' => 'Planifiez des sauvegardes régulières de la base de données et des fichiers téléversés, puis vérifiez leur restauration.',
  'completion_credentials_note' => 'Protégez les identifiants administrateur et utilisez un mot de passe robuste et unique.',

    'finalizing_title' => 'Terminer l’installation',
    'finalizing_description' => 'Votre compte administrateur a été vérifié. Envoyez ce formulaire pour effectuer la dernière vérification des migrations et verrouiller l’installation.',
    'finalize_button' => 'Terminer l’installation',
];
