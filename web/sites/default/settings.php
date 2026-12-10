<?php

/**
 * @file
 * Drupal settings for Agenda Commun.
 *
 * Every value that differs between environments is read from environment
 * variables, so the very same file is used by the CI, the Docker image and
 * any server. No secret is stored in this file.
 *
 * @see ../../../.env.example
 */

// phpcs:ignoreFile

$databases['default']['default'] = [
  'driver' => 'mysql',
  'database' => getenv('DB_NAME') ?: 'drupal',
  'username' => getenv('DB_USER') ?: 'drupal',
  'password' => getenv('DB_PASSWORD') ?: '',
  'host' => getenv('DB_HOST') ?: '127.0.0.1',
  'port' => getenv('DB_PORT') ?: '3306',
  'prefix' => '',
  'collation' => 'utf8mb4_general_ci',
  'isolation_level' => 'READ COMMITTED',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
];

// Configuration is versioned in config/sync, outside the web root.
$settings['config_sync_directory'] = '../config/sync';

// Private files (and the generated hash salt) live outside the web root.
$settings['file_private_path'] = getenv('DRUPAL_PRIVATE_PATH') ?: dirname($app_root) . '/private';
$settings['file_temp_path'] = getenv('DRUPAL_TMP_PATH') ?: sys_get_temp_dir();

// The hash salt comes from the environment. When it is not provided, the
// Docker entrypoint generates one and stores it in the private files volume.
$hash_salt = (string) getenv('DRUPAL_HASH_SALT');
$hash_salt_file = $settings['file_private_path'] . '/.hash_salt';
if ($hash_salt === '' && is_readable($hash_salt_file)) {
  $hash_salt = trim((string) file_get_contents($hash_salt_file));
}
$settings['hash_salt'] = $hash_salt;

// Only accept the host names this site is published under.
$trusted_hosts = getenv('DRUPAL_TRUSTED_HOSTS') ?: 'localhost,127.0.0.1';
$settings['trusted_host_patterns'] = array_values(array_map(
  static fn (string $host): string => '^' . preg_quote(trim($host)) . '$',
  array_filter(explode(',', $trusted_hosts), static fn (string $host): bool => trim($host) !== ''),
));

// Reverse proxy (load balancer, CDN) in front of the site.
if ($proxies = getenv('DRUPAL_REVERSE_PROXY_ADDRESSES')) {
  $settings['reverse_proxy'] = TRUE;
  $settings['reverse_proxy_addresses'] = array_map('trim', explode(',', $proxies));
}

// Hardening.
$settings['update_free_access'] = FALSE;
$settings['allow_authorize_operations'] = FALSE;
$settings['file_scan_ignore_directories'] = ['node_modules', 'bower_components'];
$settings['entity_update_batch_size'] = 50;
$settings['entity_update_backup'] = TRUE;
$settings['migrate_node_migrate_type_classic'] = FALSE;

// Error display depends on the environment.
if ((getenv('DRUPAL_ENVIRONMENT') ?: 'production') === 'development') {
  $config['system.logging']['error_level'] = 'verbose';
}
else {
  $config['system.logging']['error_level'] = 'hide';
}

// Optional Redis cache. The module does not need to be enabled: its services
// are registered here, which keeps the configuration identical with or
// without Redis.
$redis_host = getenv('REDIS_HOST');
if ($redis_host && extension_loaded('redis') && file_exists($app_root . '/modules/contrib/redis/redis.services.yml')) {
  $settings['redis.connection']['interface'] = 'PhpRedis';
  $settings['redis.connection']['host'] = $redis_host;
  $settings['redis.connection']['port'] = (int) (getenv('REDIS_PORT') ?: 6379);
  if ($redis_password = getenv('REDIS_PASSWORD')) {
    $settings['redis.connection']['password'] = $redis_password;
  }
  $settings['cache_prefix'] = getenv('REDIS_PREFIX') ?: 'agenda_commun';
  $settings['cache']['default'] = 'cache.backend.redis';
  $settings['container_yamls'][] = 'modules/contrib/redis/example.services.yml';
  $settings['container_yamls'][] = 'modules/contrib/redis/redis.services.yml';
  $class_loader->addPsr4('Drupal\\redis\\', 'modules/contrib/redis/src');
}

// Local overrides (never versioned).
if (file_exists($app_root . '/' . $site_path . '/settings.local.php')) {
  include $app_root . '/' . $site_path . '/settings.local.php';
}
