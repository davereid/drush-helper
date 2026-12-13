<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use Consolidation\AnnotatedCommand\Hooks\HookManager;
use DaveReid\DrushHelper\CacheClearSubscriber;
use DaveReid\DrushHelper\CacheTypes;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Drush\Drush;
use Drush\Event\CacheClearEvent;

/**
 * Adds the libraries and bootstrap types to cache:clear in Drush 12 to 14.
 *
 * Drush 15 dispatches its event through Drupal's dispatcher, where
 * CacheClearSubscriber handles it.
 */
class CacheDrushCommands extends DrushCommands {

  public function __construct() {
    parent::__construct();
    // Drush 14 dispatches an event through its own dispatcher, and only
    // discovers listeners in modules and drush folders, not in packages.
    if (class_exists(CacheClearEvent::class)) {
      Drush::getContainer()->get('eventDispatcher')->addListener(CacheClearEvent::class, (new CacheClearSubscriber())->addTypes(...));
    }
  }

  /**
   * Adds this package's cache types.
   *
   * @param array<string, callable> $types
   *   Drush's cache:clear types.
   */
  #[CLI\Hook(type: HookManager::ON_EVENT, target: 'cache-clear')]
  public function addTypes(array &$types, bool $include_bootstrapped_types): void {
    if ($include_bootstrapped_types) {
      $types += CacheTypes::get($types);
    }
  }

}
