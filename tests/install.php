<?php
// Installs Drupal on SQLite, and this module in it.
declare(strict_types=1);

chdir("$argv[1]/web");
$autoloader = require 'autoload.php';
require_once 'core/includes/install.core.inc';
install_drupal($autoloader, [
    'interactive' => false,
    'site_path' => 'sites/default',
    'parameters' => ['profile' => 'minimal', 'langcode' => 'en'],
    'forms' => [
        'install_settings_form' => ['driver' => 'Drupal\\sqlite\\Driver\\Database\\sqlite', 'Drupal\\sqlite\\Driver\\Database\\sqlite' => ['database' => 'sites/default/files/.ht.sqlite'], 'sqlite' => ['database' => 'sites/default/files/.ht.sqlite']],
        'install_configure_form' => [
            'site_name' => 'Shop', 'site_mail' => 'me@example.com', 'account' => ['name' => 'me', 'mail' => 'me@example.com', 'pass' => ['pass1' => 'pw', 'pass2' => 'pw']],
            'enable_update_status_module' => false, 'enable_update_status_emails' => null,
        ],
    ],
]);
Drupal::service('module_installer')->install(['scraper_check', 'page_cache', 'dblog']);
Drupal::configFactory()->getEditable('system.performance')->set('cache.page.max_age', 600)->save();
Drupal::configFactory()->getEditable('user.settings')->set('register', 'visitors')->save();
drupal_flush_all_caches();
echo 'installed';
