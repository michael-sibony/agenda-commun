<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_migrate\Hook;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations of the Agenda Commun sample content module.
 */
final class AgendaCommunMigrateHooks {

  public function __construct(
    #[Autowire(service: 'extension.list.module')]
    private readonly ModuleExtensionList $moduleExtensionList,
    #[Autowire(param: 'app.root')]
    private readonly string $appRoot,
  ) {}

  /**
   * Implements hook_migration_plugins_alter().
   *
   * The CSV files are declared relative to the module in the migrations, so
   * the import works whatever the current directory and the install path.
   *
   * @param array<string, array<string, mixed>> $migrations
   *   The migration plugin definitions.
   */
  #[Hook('migration_plugins_alter')]
  public function migrationPluginsAlter(array &$migrations): void {
    $module_path = $this->appRoot . '/' . $this->moduleExtensionList->getPath('agenda_commun_migrate');
    foreach ($migrations as $id => $migration) {
      $path = $migration['source']['path'] ?? NULL;
      if (!str_starts_with((string) $id, 'agenda_commun_') || ($migration['source']['plugin'] ?? NULL) !== 'csv' || !is_string($path) || str_starts_with($path, '/')) {
        continue;
      }
      $migrations[$id]['source']['path'] = $module_path . '/' . $path;
    }
  }

}
