<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\EventSubscriber;

use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Config\StorageCopyTrait;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Config\StorageTransformEvent;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Site\Settings;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Imports nothing, instead of failing, when there's no configuration to import.
 *
 * Core rejects an import with no configuration in its default collection,
 * since applying it would delete all of the site's configuration, so
 * `drush config:import` and `drush deploy` fail on sites that don't export
 * their configuration. This fills the empty storage being imported with the
 * active configuration, so the import finds no changes. It only acts on the
 * command line, when core would reject the import anyway.
 *
 * Sites turn it off in settings.php:
 * @code
 * $settings['drush_helper_skip_empty_config_import'] = FALSE;
 * @endcode
 *
 * @todo Deprecate this once core supports sites that don't use configuration
 *   sync, in https://www.drupal.org/project/drupal/issues/3646468.
 *
 * @see \Drupal\system\SystemConfigSubscriber::onConfigImporterValidateNotEmpty()
 *
 * @internal
 *   The commands are the API, not this class.
 */
final class EmptyConfigImportSubscriber implements EventSubscriberInterface {

  use StorageCopyTrait;

  public function __construct(
    private readonly StorageInterface $activeStorage,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Replaces an empty storage being imported with the active configuration.
   */
  public function onImportTransform(StorageTransformEvent $event): void {
    $storage = $event->getStorage();
    // The configuration synchronization page uses the same transformation, and
    // keeps core's "There is no staged configuration." message this way.
    if (PHP_SAPI !== 'cli' || !Settings::get('drush_helper_skip_empty_config_import', TRUE) || $storage->listAll() !== []) {
      return;
    }
    self::replaceStorageContents($this->activeStorage, $storage);
    $this->loggerFactory->get('helper')->warning('The configuration to import is empty, so the active configuration was kept. To fail on empty imports instead, set $settings[\'drush_helper_skip_empty_config_import\'] to FALSE.');
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Run before other subscribers, such as Config Ignore's, add active
    // configuration to the storage, which would hide that it was empty.
    return [ConfigEvents::STORAGE_TRANSFORM_IMPORT => ['onImportTransform', 1000]];
  }

}
