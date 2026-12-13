<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drupal\Core\Cache\Cache;

/**
 * Extra types for Drush's cache:clear command.
 */
final class CacheTypes {

  /**
   * Gets the extra types, built on Drush's own css-js and bin types.
   *
   * @param array<string, callable> $types
   *   Drush's cache:clear types.
   *
   * @return array<string, callable>
   *   The libraries and bootstrap types.
   */
  public static function get(array $types): array {
    return [
      // Library definitions, and the aggregated CSS and JavaScript built from them.
      'libraries' => function () use ($types): void {
        Cache::invalidateTags(['library_info']);
        $types['css-js']();
      },
      // Helper's shortcut for "cache:clear bin bootstrap".
      'bootstrap' => fn () => $types['bin'](['bootstrap']),
    ];
  }

}
