<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Update\UpdateHookRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists, gets, sets and deletes modules' schema versions.
 *
 * The schema version is the last hook_update_N() a module ran, so updatedb
 * runs the higher ones.
 */
final class SchemaVersions {

  public function __construct(
    private readonly UpdateHookRegistry $registry,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Creates the helper from the container.
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('update.update_hook_registry'), $container->get('module_handler'), $container->get('logger.factory')->get('update'));
  }

  /**
   * Lists modules' schema versions, including the ones of removed modules.
   *
   * @param string|null $module
   *   One module to list, or NULL for all of them.
   *
   * @return list<array{module: string, schema: int, latest: string, last_removed: string, status: string}>
   *   Rows sorted by module. "latest" is the newest hook_update_N(),
   *   "last_removed" is hook_update_last_removed(), and "status" is current,
   *   pending or removed.
   */
  public function getList(?string $module = NULL): array {
    $versions = $this->registry->getAllInstalledVersions();
    if ($module !== NULL) {
      if (!isset($versions[$module])) {
        throw new \InvalidArgumentException(sprintf('%s has no schema version.', $module));
      }
      $versions = [$module => $versions[$module]];
    }
    ksort($versions);
    $rows = [];
    foreach ($versions as $name => $schema) {
      if (!$this->moduleHandler->moduleExists($name)) {
        $rows[] = ['module' => $name, 'schema' => $schema, 'latest' => '', 'last_removed' => '', 'status' => 'removed'];
        continue;
      }
      $available = $this->getAvailable($name);
      $latest = $available ? max($available) : NULL;
      $rows[] = [
        'module' => $name,
        'schema' => $schema,
        'latest' => (string) $latest,
        'last_removed' => (string) $this->getLastRemoved($name),
        'status' => $latest !== NULL && $latest > $schema ? 'pending' : 'current',
      ];
    }
    return $rows;
  }

  /**
   * Gets the module named, or asks for one to list, defaulting to all.
   *
   * @return string|null
   *   The module, or NULL for all of them.
   */
  public function chooseModuleToList(SymfonyStyle $io, bool $interactive, ?string $module): ?string {
    if ($module !== NULL || !$interactive) {
      return $module;
    }
    $modules = array_keys($this->registry->getAllInstalledVersions());
    sort($modules);
    $module = self::ask($io, 'Module, or "all"', ['all', ...$modules], 'all');
    return $module === 'all' ? NULL : $module;
  }

  /**
   * Gets an installed module's schema version.
   *
   * @throws \InvalidArgumentException
   *   If the module isn't installed.
   */
  public function get(string $module): int {
    $this->assertInstalled($module);
    return $this->registry->getInstalledVersion($module);
  }

  /**
   * Gets the module named, or asks for an installed one.
   *
   * @param \Symfony\Component\Console\Style\SymfonyStyle $io
   *   The command's input and output.
   * @param bool $interactive
   *   Whether the command can ask.
   * @param string|null $module
   *   The module given, if any.
   *
   * @throws \InvalidArgumentException
   *   If no module is named and the command can't ask, or the one named
   *   isn't installed.
   */
  public function chooseModule(SymfonyStyle $io, bool $interactive, ?string $module): string {
    if ($module === NULL) {
      if (!$interactive) {
        throw new \InvalidArgumentException('Give the module.');
      }
      $modules = array_keys($this->moduleHandler->getModuleList());
      sort($modules);
      $module = self::ask($io, 'Module', $modules);
    }
    $this->assertInstalled($module);
    return $module;
  }

  /**
   * Gets the version given, or asks for one, as a schema version to set.
   *
   * @param \Symfony\Component\Console\Style\SymfonyStyle $io
   *   The command's input and output.
   * @param bool $interactive
   *   Whether the command can ask.
   * @param string $module
   *   The module.
   * @param string|null $version
   *   A version, such as 9001, or "current-1" or "current+1".
   *
   * @throws \InvalidArgumentException
   *   If the version isn't valid, or is lower than core or the module's
   *   hook_update_last_removed() allows.
   */
  public function chooseVersion(SymfonyStyle $io, bool $interactive, string $module, ?string $version): int {
    $current = $this->get($module);
    if ($version === NULL) {
      if (!$interactive) {
        throw new \InvalidArgumentException('Give the schema version.');
      }
      $versions = $this->getVersionChoices($module);
      if (!$versions) {
        throw new \RuntimeException(sprintf('There are no other schema versions to set for %s.', $module));
      }
      $io->note(sprintf('The %s module is at schema version %d.', $module, $current));
      // Keyed by version, since choice() returns the selected key.
      $version = (string) $io->choice('Choose a schema version', array_combine($versions, $versions));
    }

    if (!preg_match('/^(?:current([+-]))?(\d+)$/', $version, $matches)) {
      throw new \InvalidArgumentException(sprintf('%s is not a schema version: give a number, or current-N or current+N.', $version));
    }
    $result = match ($matches[1]) {
      '+' => $current + (int) $matches[2],
      '-' => $current - (int) $matches[2],
      default => (int) $matches[2],
    };
    if ($result < \Drupal::CORE_MINIMUM_SCHEMA_VERSION) {
      throw new \InvalidArgumentException(sprintf('The schema version can\'t be lower than %d.', \Drupal::CORE_MINIMUM_SCHEMA_VERSION));
    }
    $lastRemoved = $this->getLastRemoved($module);
    if ($lastRemoved !== NULL && $result < $lastRemoved) {
      throw new \InvalidArgumentException(sprintf('%d is lower than %s_update_last_removed(), %d: updatedb would refuse to run %s\'s updates.', $result, $module, $lastRemoved, $module));
    }
    return $result;
  }

  /**
   * Sets a module's schema version.
   */
  public function set(string $module, int $version): void {
    $old = $this->registry->getInstalledVersion($module);
    $this->registry->setInstalledVersion($module, $version);
    $this->logger->notice('Set the schema version of @module from @old to @new.', [
      '@module' => $module,
      '@old' => $old,
      '@new' => $version,
    ]);
  }

  /**
   * Gets the module named, or asks which removed modules' schemas to delete.
   *
   * @return string[]
   *   The modules.
   *
   * @throws \InvalidArgumentException
   *   If no module is named and the command can't ask, or the one named has
   *   no schema version.
   * @throws \RuntimeException
   *   If no removed modules have schema versions.
   */
  public function getModulesToDelete(SymfonyStyle $io, bool $interactive, ?string $module): array {
    if ($module !== NULL) {
      if ($this->registry->getInstalledVersion($module) === UpdateHookRegistry::SCHEMA_UNINSTALLED) {
        throw new \InvalidArgumentException(sprintf('%s has no schema version.', $module));
      }
      if ($this->moduleHandler->moduleExists($module)) {
        $io->caution(sprintf('%s is installed: uninstall it instead, unless you know its schema version is wrong.', $module));
      }
      return [$module];
    }
    if (!$interactive) {
      throw new \InvalidArgumentException('Give the module.');
    }

    $removed = array_column(array_filter($this->getList(), fn (array $row): bool => $row['status'] === 'removed'), 'module');
    if (!$removed) {
      throw new \RuntimeException('No removed modules have schema versions.');
    }
    // Keyed by module, since choice() returns the selected keys.
    $selected = (array) $io->choice('Choose the removed modules whose schema versions to delete', ['all' => 'All'] + array_combine($removed, $removed), NULL, TRUE);
    return in_array('all', $selected, TRUE) ? $removed : array_values($selected);
  }

  /**
   * Deletes modules' schema versions.
   */
  public function delete(string ...$modules): void {
    foreach ($modules as $module) {
      $old = $this->registry->getInstalledVersion($module);
      $this->registry->deleteInstalledVersion($module);
      $this->logger->notice('Deleted the schema version of @module, which was @old.', [
        '@module' => $module,
        '@old' => $old,
      ]);
    }
  }

  /**
   * Lists modules with their schema versions, such as "gone (9001)".
   */
  public function describe(string ...$modules): string {
    return implode(', ', array_map(fn (string $module): string => sprintf('%s (%d)', $module, $this->registry->getInstalledVersion($module)), $modules));
  }

  /**
   * Asks for one of a list of values, with autocomplete.
   *
   * @param \Symfony\Component\Console\Style\SymfonyStyle $io
   *   The command's input and output.
   * @param string $label
   *   The question.
   * @param string[] $values
   *   The values to choose from.
   * @param string|null $default
   *   The default value, if any.
   */
  private static function ask(SymfonyStyle $io, string $label, array $values, ?string $default = NULL): string {
    // Drush 13 and 14 prompt with Laravel Prompts: suggest() autocompletes.
    if (method_exists($io, 'suggest')) {
      return $io->suggest($label, $values, default: (string) $default, required: TRUE, validate: fn (string $value): ?string => in_array($value, $values, TRUE) ? NULL : sprintf('%s is not one of the choices.', $value));
    }
    $question = (new Question($label, $default))
      ->setAutocompleterValues($values)
      ->setValidator(fn (?string $value): string => in_array($value, $values, TRUE) ? $value : throw new \InvalidArgumentException(sprintf('%s is not one of the choices.', $value)));
    return $io->askQuestion($question);
  }

  /**
   * Throws an exception if a module isn't installed.
   */
  private function assertInstalled(string $module): void {
    if (!$this->moduleHandler->moduleExists($module)) {
      throw new \InvalidArgumentException(sprintf('The %s module is not installed.', $module));
    }
  }

  /**
   * Gets a module's hook_update_N() numbers.
   *
   * @return int[]
   *   The numbers.
   */
  private function getAvailable(string $module): array {
    // Core scans for update functions once, on the first call, for every
    // module, so every module's install file has to be loaded before it.
    foreach (array_keys($this->moduleHandler->getModuleList()) as $name) {
      $this->moduleHandler->loadInclude($name, 'install');
    }
    return $this->registry->getAvailableUpdates($module);
  }

  /**
   * Gets the module's hook_update_last_removed() value, if it has one.
   */
  private function getLastRemoved(string $module): ?int {
    $this->moduleHandler->loadInclude($module, 'install');
    $lastRemoved = $this->moduleHandler->invoke($module, 'update_last_removed');
    return $lastRemoved === NULL ? NULL : (int) $lastRemoved;
  }

  /**
   * Gets the schema versions to offer for a module, as Helper did.
   *
   * @return int[]
   *   The lowest version allowed, its updates, and one below the current
   *   version, without the current version.
   */
  private function getVersionChoices(string $module): array {
    $current = $this->get($module);
    $minimum = $this->getLastRemoved($module) ?? \Drupal::CORE_MINIMUM_SCHEMA_VERSION;
    $versions = [$minimum, ...$this->getAvailable($module), $current - 1];
    $versions = array_unique(array_filter($versions, fn (int $version): bool => $version !== $current && $version >= $minimum));
    sort($versions);
    return $versions;
  }

}
