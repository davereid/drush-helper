<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Drupal\Core\Update\UpdateRegistry;
use Drush\Commands\core\DeployHookCommands;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists and resets post-update or deploy hooks, for modules and themes.
 *
 * Drupal records the hooks that have run in a key/value list. Resetting one
 * removes it from that list, so updatedb or deploy:hook runs it again.
 *
 * @internal
 *   The commands are the API, not this class.
 */
final class UpdateHooks {

  /**
   * HOOK_post_update_NAME(), which updatedb runs.
   */
  public const POST_UPDATE = 'post_update';

  /**
   * HOOK_deploy_NAME(), which Drush's deploy:hook runs.
   */
  public const DEPLOY = 'deploy';

  /**
   * Constructs the helper.
   *
   * @param \Drupal\Core\Update\UpdateRegistry $registry
   *   The registry of the hooks in the code.
   * @param \Drupal\Core\KeyValueStore\KeyValueStoreInterface $keyValue
   *   The key/value collection that lists the hooks that have run.
   * @param string $type
   *   self::POST_UPDATE or self::DEPLOY.
   * @param string[] $extensions
   *   The installed modules and themes.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger that records each reset.
   */
  public function __construct(
    private readonly UpdateRegistry $registry,
    private readonly KeyValueStoreInterface $keyValue,
    private readonly string $type,
    private readonly array $extensions,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Creates the helper for one kind of hook.
   */
  public static function create(ContainerInterface $container, string $type): self {
    $extensions = array_merge(
      array_keys($container->get('module_handler')->getModuleList()),
      array_keys($container->get('theme_handler')->listInfo()),
    );
    $logger = $container->get('logger.factory')->get('update');
    if ($type === self::POST_UPDATE) {
      return new self($container->get('update.post_update_registry'), $container->get('keyvalue')->get('post_update'), $type, $extensions, $logger);
    }
    return new self(self::createDeployRegistry($container), $container->get('keyvalue')->get('deploy_hook'), self::DEPLOY, $extensions, $logger);
  }

  /**
   * Creates the registry of deploy hooks, which core doesn't provide.
   */
  private static function createDeployRegistry(ContainerInterface $container): UpdateRegistry {
    // Drush 12 and 13 build it for their own deploy:hook command, which also
    // covers Drupal 10's older constructors.
    // @phpstan-ignore function.alreadyNarrowedType, function.impossibleType (Only Drush 12 and 13 have it.)
    if (method_exists(DeployHookCommands::class, 'getRegistry')) {
      return DeployHookCommands::getRegistry();
    }
    // Drush 14 and 15 don't have that method: build it as Drush 15's deploy
    // commands do. Both require Drupal 11.3 or later, whose constructor takes
    // the update type, and from 11.5 a memory cache before it.
    $arguments = [
      $container->getParameter('app.root'),
      $container->getParameter('site.path'),
      $container->get('module_handler')->getModuleList(),
      $container->get('keyvalue')->get('deploy_hook'),
      $container->get('theme_handler'),
    ];
    if (property_exists(UpdateRegistry::class, 'memoryCache')) {
      $arguments[] = $container->get('cache.memory');
    }
    // @phpstan-ignore argument.missing (Drupal 11.5 added the memory cache, which $arguments has when it exists.)
    return new UpdateRegistry(...$arguments, updateType: self::DEPLOY);
  }

  /**
   * Lists the hooks: the ones that have run, then the pending ones.
   *
   * @return list<array{extension: string, name: string, status: string}>
   *   The hooks that have run in the order they were recorded, then pending
   *   hooks in the order they'll run, then removed post-update hooks
   *   (hook_removed_post_updates()) that aren't recorded. Status is "done",
   *   "pending" or "removed". Installing an extension records its existing
   *   post-update hooks without running them, so they're "done" too.
   */
  public function getList(): array {
    // Loads the hook files, which getRemovedPostUpdates() needs.
    $pending = $this->registry->getPendingUpdateFunctions();
    $removed = [];
    if ($this->type === self::POST_UPDATE) {
      foreach ($this->extensions as $extension) {
        $removed += $this->registry->getRemovedPostUpdates($extension);
      }
    }

    $rows = [];
    $done = $this->getDone();
    foreach ($done as $function) {
      $rows[] = $this->row($function, isset($removed[$function]) ? 'removed' : 'done');
    }
    foreach ($pending as $function) {
      $rows[] = $this->row($function, 'pending');
    }
    foreach (array_diff(array_keys($removed), $done) as $function) {
      $rows[] = $this->row($function, 'removed');
    }
    return $rows;
  }

  /**
   * Lists the hooks that have run, optionally for one extension.
   *
   * @return string[]
   *   Function names, in the order they were recorded.
   */
  public function getDone(?string $extension = NULL): array {
    $done = $this->keyValue->get('existing_updates', []);
    if ($extension !== NULL) {
      $done = array_filter($done, fn (string $function): bool => $this->split($function)['extension'] === $extension);
    }
    return array_values($done);
  }

  /**
   * Gets the hooks a reset command should reset.
   *
   * @param \Symfony\Component\Console\Style\SymfonyStyle $io
   *   The command's input and output, to ask which hooks to reset.
   * @param bool $interactive
   *   Whether the command can ask.
   * @param string|null $extension
   *   The extension argument.
   * @param string|null $name
   *   The name argument.
   *
   * @return string[]
   *   The function names: the one the arguments name, or the ones chosen.
   *
   * @throws \InvalidArgumentException
   *   If the named hook hasn't run, or there's no name and no way to ask.
   * @throws \RuntimeException
   *   If no hooks have run, for the extension if one is given.
   */
  public function getFunctionsToReset(SymfonyStyle $io, bool $interactive, ?string $extension, ?string $name): array {
    if ($extension !== NULL && $name !== NULL) {
      $function = $this->getFunctionName($extension, $name);
      if (!in_array($function, $this->getDone(), TRUE)) {
        throw new \InvalidArgumentException(sprintf('%s() has not run.', $function));
      }
      return [$function];
    }
    if (!$interactive) {
      throw new \InvalidArgumentException('Give the extension and the hook name.');
    }

    $done = $this->getDone($extension);
    if (!$done) {
      throw new \RuntimeException($extension === NULL ? sprintf('No hook_%s functions have run.', $this->type) : sprintf('No %s_%s functions have run.', $extension, $this->type));
    }
    // Keyed by function name, since choice() returns the selected keys.
    $choices = array_combine($done, $done);
    // Only for one extension: resetting every post-update hook would also run
    // every core one again, and some aren't safe to run twice.
    if ($extension !== NULL) {
      $choices = ['all' => 'All'] + $choices;
    }
    $selected = (array) $io->choice('Choose the hooks to reset', $choices, NULL, TRUE);
    return in_array('all', $selected, TRUE) ? $done : array_values($selected);
  }

  /**
   * Gets a hook's function name.
   */
  public function getFunctionName(string $extension, string $name): string {
    return "{$extension}_{$this->type}_{$name}";
  }

  /**
   * Splits a function name into its extension and hook name.
   *
   * @return array{extension: string, name: string}
   *   The extension and name, read with the same pattern as core's
   *   UpdateRegistry.
   */
  public function split(string $function): array {
    preg_match('/^(?<extension>.+)_' . $this->type . '_(?<name>.+)$/', $function, $matches);
    return ['extension' => $matches['extension'] ?? '', 'name' => $matches['name'] ?? $function];
  }

  /**
   * Marks hooks as not run, so they run again.
   */
  public function reset(string ...$functions): void {
    $this->keyValue->set('existing_updates', array_values(array_diff($this->getDone(), $functions)));
    foreach ($functions as $function) {
      $this->logger->info('Reset @function, so it runs again.', ['@function' => $function]);
    }
  }

  /**
   * Builds one row of getList().
   *
   * @return array{extension: string, name: string, status: string}
   *   The row.
   */
  private function row(string $function, string $status): array {
    return $this->split($function) + ['status' => $status];
  }

}
