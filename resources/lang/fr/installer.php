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
  'deployment_headless' => 'Headless — API REST uniquement',
  'deployment_both' => 'Both — interface CMS Laravel et API REST',
  'deployment_mode_help' => 'L’installateur et le contrôle de santé restent disponibles dans tous les modes. Le backend Laravel et la base de données restent toujours actifs.',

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
];

