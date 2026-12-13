<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drush\Event\CacheClearEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the libraries and bootstrap types to cache:clear in Drush 14 and 15.
 *
 * Their cache:clear dispatches its event through Drupal's event dispatcher.
 */
final class CacheClearSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [CacheClearEvent::class => 'addTypes'];
  }

  /**
   * Adds this package's cache types.
   */
  public function addTypes(CacheClearEvent $event): void {
    foreach (CacheTypes::get($event->getTypes()) as $name => $callback) {
      $event->addType($name, $callback);
    }
  }

}
