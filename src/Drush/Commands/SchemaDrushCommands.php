<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use DaveReid\DrushHelper\SchemaVersions;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;
use Drush\Exceptions\UserAbortException;

/**
 * Lists, gets, sets and deletes modules' schema versions, for Drush 12 to 14.
 *
 * Drush 15 runs the same commands on core's dr: see src/Command.
 */
class SchemaDrushCommands extends DrushCommands {

  /**
   * Lists schema versions, with newest and last removed updates.
   *
   * Includes the schema versions left by removed modules.
   *
   * @param string|null $module
   *   One module, or NULL to ask.
   * @param array<string, mixed> $options
   *   The command's options.
   */
  #[CLI\Command(name: 'updatedb:schema-list')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'module', description: 'One module. Asks, with all of them as the default, when not given.')]
  #[CLI\FieldLabels(labels: [
    'module' => 'Module',
    'schema' => 'Schema',
    'latest' => 'Latest',
    'last_removed' => 'Last removed',
    'status' => 'Status',
  ])]
  #[CLI\FilterDefaultField(field: 'status')]
  #[CLI\Usage(name: 'drush updatedb:schema-list --no-interaction --filter=status=removed', description: 'Lists the schema versions left by removed modules.')]
  public function list(?string $module = NULL, array $options = ['format' => 'table']): RowsOfFields {
    $schema = $this->schema();
    return new RowsOfFields($schema->getList($schema->chooseModuleToList($this->io(), $this->input()->isInteractive(), $module)));
  }

  /**
   * Prints a module's schema version.
   */
  #[CLI\Command(name: 'updatedb:schema-get', aliases: ['module:schema-version:get', 'msvg'])]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'module', description: 'The module. Asks for one when not given.')]
  #[CLI\Usage(name: 'drush updatedb:schema-get system', description: 'Prints the system module\'s schema version.')]
  public function get(?string $module = NULL): string {
    $schema = $this->schema();
    return (string) $schema->get($schema->chooseModule($this->io(), $this->input()->isInteractive(), $module));
  }

  /**
   * Sets a module's schema version, so updatedb runs the updates after it.
   *
   * @throws \Drush\Exceptions\UserAbortException
   */
  #[CLI\Command(name: 'updatedb:schema-set', aliases: ['module:schema-version:set', 'msvs'])]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'module', description: 'The module. Asks for one when not given.')]
  #[CLI\Argument(name: 'version', description: 'The schema version, or current-N or current+N. Asks for one when not given.')]
  #[CLI\Usage(name: 'drush updatedb:schema-set my_module current-1', description: 'Runs my_module\'s last update again on the next updatedb.')]
  public function set(?string $module = NULL, ?string $version = NULL): void {
    $schema = $this->schema();
    $interactive = $this->input()->isInteractive();
    $module = $schema->chooseModule($this->io(), $interactive, $module);
    $current = $schema->get($module);
    $version = $schema->chooseVersion($this->io(), $interactive, $module, $version);
    if ($version === $current) {
      $this->io()->success(sprintf('%s is already at schema version %d.', $module, $current));
      return;
    }
    if (!$this->io()->confirm(sprintf('Set %s from schema version %d to %d?', $module, $current, $version))) {
      throw new UserAbortException();
    }
    if (!$this->getConfig()->simulate()) {
      $schema->set($module, $version);
    }
    $this->io()->success(sprintf('Set %s from schema version %d to %d.', $module, $current, $version));
  }

  /**
   * Deletes a module's schema version, such as one left by a removed module.
   *
   * @throws \Drush\Exceptions\UserAbortException
   */
  #[CLI\Command(name: 'updatedb:schema-delete', aliases: [
    'module:schema-version:delete',
    'msvd',
    'module:schema-version:cleanup',
    'msvc',
  ])]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'module', description: 'The module. Asks which removed modules\' schema versions to delete when not given.')]
  #[CLI\Usage(name: 'drush updatedb:schema-delete', description: 'Asks which removed modules\' schema versions to delete, with "All" first.')]
  public function delete(?string $module = NULL): void {
    $schema = $this->schema();
    $modules = $schema->getModulesToDelete($this->io(), $this->input()->isInteractive(), $module);
    if (!$modules) {
      $this->io()->success('No removed modules have schema versions.');
      return;
    }
    $list = $schema->describe(...$modules);
    if (!$this->io()->confirm(sprintf('Delete the schema versions of %s?', $list))) {
      throw new UserAbortException();
    }
    if (!$this->getConfig()->simulate()) {
      $schema->delete(...$modules);
    }
    $this->io()->success(sprintf('Deleted the schema versions of %s.', $list));
  }

  /**
   * Gets the schema version helper.
   */
  protected function schema(): SchemaVersions {
    return SchemaVersions::create(\Drupal::getContainer());
  }

}
